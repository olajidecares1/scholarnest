<?php

namespace App\Http\Middleware;

use App\Models\SecurityEvent;
use App\Services\Security\SecurityMonitor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * The front door: turns away blocked addresses, and spots what only an
 * attacker sends.
 *
 *   Hacking tools (by the name they give) and scanner addresses (/.env,
 *   /wp-login.php, /.git ...): no real user ever sends either, so the address
 *   is blocked the first time.
 *   Break-in code in the address (database tricks, script injection, reading
 *   server files): the request is refused, and three blocks the address.
 *   Only the address, never what is typed into a form: a teacher's remark
 *   may say anything.
 *   Floods: counted only for requests with no session cookie, so a school
 *   full of signed-in pupils on one address is never counted at all.
 *   Afterwards: many missing pages from someone not signed in (a scanner
 *   working through a list), and pages refused to someone signed in
 *   (recorded, not blocked: a plan limit refuses pages too).
 *
 * Runs after TrustProxies, so the address is the visitor's. Everything is
 * recorded by SecurityMonitor, which never blocks an address it cannot tell
 * is one visitor's.
 */
class Firewall
{
    private const TOOLS = '/sqlmap|nikto|nmap|masscan|zgrab|wpscan|acunetix|nessus|openvas|dirbuster|gobuster|\bffuf\b|nuclei|hydra|w3af|havij|jorgee|fuzz faster|netsparker|appscan|burpcollaborator|commix|xsstrike|whatweb/i';

    private const SCANNER_PATHS = '#^/(?:\.env|\.git|\.svn|\.hg|\.aws|\.ssh|\.ds_store|\.htaccess|\.htpasswd|wp-admin|wp-login\.php|wp-content|wp-includes|wp-config|xmlrpc\.php|phpmyadmin|pma|myadmin|mysqladmin|adminer(?:\.php)?|phpinfo\.php|info\.php|server-status|cgi-bin|vendor/phpunit|eval-stdin\.php|shell\.php|c99\.php|r57\.php|wso\.php|actuator|boaform|hnap1|solr/admin|console/login|manager/html|telescope|_ignition|debug/default|config\.php|configuration\.php|backup(?:\.zip|\.sql|\.tar\.gz)|dump\.sql|database\.sql|db\.sql)(?:/|$|\?)#i';

    /** Missing pages every browser asks for on its own. */
    private const EVERYDAY_MISSING = '#^/(?:favicon\.ico|apple-touch-icon[\w.-]*\.png|robots\.txt|sitemap[\w.-]*\.xml|\.well-known/.*|browserconfig\.xml|ads\.txt|manifest\.json|service-worker\.js|sw\.js)$#i';

    private const INJECTION = [
        '/union(?:\s|\+|\/\*.*?\*\/)+(?:all(?:\s|\+)+)?select/i',
        '/\bselect\b.{1,80}\bfrom\b.{1,80}\binformation_schema\b/i',
        '/(?:\'|")\s*or\s*(?:\'|")?\d+(?:\'|")?\s*=\s*(?:\'|")?\d+/i',
        '/\b(?:sleep|benchmark|pg_sleep)\s*\(\s*\d/i',
        '/\bwaitfor\s+delay\b/i',
        '/\b(?:load_file|into\s+(?:out|dump)file)\b/i',
        '/;\s*(?:drop|truncate|alter)\s+table\b/i',
        '/<\s*script\b/i',
        '/javascript\s*:/i',
        '/\bon(?:error|load|mouseover|focus)\s*=/i',
        '/document\.cookie/i',
        '/(?:\.\.[\/\\\\]){2,}/',
        '/\/etc\/(?:passwd|shadow|hosts)\b/i',
        '/\b(?:php|expect|zip|phar):\/\//i',
        '/\bfile:\/\//i',
        '/[;|`]\s*(?:cat|wget|curl|bash|sh|nc|python|perl)\s/i',
        '/\$\{jndi:/i',
    ];

    public function __construct(private readonly SecurityMonitor $monitor) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up')) {
            return $next($request);
        }

        $ip = SecurityMonitor::clientIp($request);

        if ($this->monitor->isBlocked($ip)) {
            return $this->refuse('Your internet address has been blocked from this website after suspicious activity.');
        }

        if (preg_match(self::TOOLS, (string) $request->userAgent())) {
            $this->monitor->record($request, 'attack.tool', SecurityEvent::HIGH, 'A hacking tool visited: '.mb_substr((string) $request->userAgent(), 0, 120));
            $this->monitor->block((string) $ip, (int) config('security.tool_block_minutes'), 'Hacking tool', request: $request);

            return $this->refuse();
        }

        $path = '/'.ltrim($request->path(), '/');

        if (preg_match(self::SCANNER_PATHS, $path)) {
            $this->monitor->record($request, 'attack.scan', SecurityEvent::HIGH, "Looked for {$path}, which only attackers look for");
            $this->monitor->block((string) $ip, (int) config('security.tool_block_minutes'), "Scanner ({$path})", request: $request);

            return $this->refuse();
        }

        if ($pattern = $this->injection($request)) {
            $limit = config('security.limits.injection');
            $this->monitor->record($request, 'attack.injection', SecurityEvent::HIGH, 'Break-in code in the address', ['matched' => $pattern, 'query' => mb_substr((string) $request->getQueryString(), 0, 500)]);
            $this->monitor->strike($request, 'injection', $limit['attempts'], $limit['minutes'], $limit['block_minutes'], 'Break-in code in the address');

            return $this->refuse();
        }

        if ($this->anonymous($request)) {
            $limit = config('security.limits.flood');

            if ($ip !== null && $this->monitor->count("security:flood:{$ip}", $limit['minutes']) === $limit['attempts']) {
                $this->monitor->record($request, 'flood', SecurityEvent::HIGH, "Over {$limit['attempts']} requests a minute from one address, none signed in");
                $this->monitor->block($ip, $limit['block_minutes'], 'Request flood', request: $request);
            }
        }

        $response = $next($request);

        $this->afterwards($request, $response, $ip);

        return $response;
    }

    /**
     * A request that is nobody's: no session cookie and no app token. Every
     * browser has the cookie from its first page on, and the mobile app
     * sends its token, so only scripts and first visits are counted.
     */
    private function anonymous(Request $request): bool
    {
        return ! $request->cookies->has((string) config('session.cookie'))
            && ! $request->headers->has('Authorization')
            && ! $request->is('api/*');
    }

    /** The pattern a link's address and query match, if any. */
    private function injection(Request $request): ?string
    {
        $raw = (string) $request->getRequestUri();
        $decoded = rawurldecode(rawurldecode(str_replace('+', ' ', $raw)));

        foreach (self::INJECTION as $pattern) {
            if (preg_match($pattern, $decoded)) {
                return $pattern;
            }
        }

        return null;
    }

    private function afterwards(Request $request, Response $response, ?string $ip): void
    {
        $status = $response->getStatusCode();

        if ($ip === null || ! in_array($status, [403, 404, 429], true)) {
            return;
        }

        [$guard, $user] = $this->signedIn();

        if ($status === 404) {
            if ($user !== null || ! $this->anonymous($request) || preg_match(self::EVERYDAY_MISSING, '/'.ltrim($request->path(), '/'))) {
                return;
            }

            $limit = config('security.limits.not_found');

            if ($this->monitor->count("security:404:{$ip}", $limit['minutes']) === $limit['attempts']) {
                $this->monitor->record($request, 'probe.not_found', SecurityEvent::HIGH, "{$limit['attempts']} missing pages in {$limit['minutes']} minutes, not signed in: someone working through a list");
                $this->monitor->block($ip, $limit['block_minutes'], 'Probing for missing pages', request: $request);
            }

            return;
        }

        // Refused pages and rate limits: recorded once per address and page
        // every ten minutes, so a page refreshed in frustration is one line.
        $path = '/'.ltrim($request->path(), '/');

        if (! Cache::add('security:seen:'.$status.':'.$ip.':'.sha1($path), true, now()->addMinutes(10))) {
            return;
        }

        if ($status === 403 && $user !== null) {
            $this->monitor->record($request, 'access.denied', SecurityEvent::LOW, 'Tried a page they are not allowed to open', actor: $user, guard: $guard);
        } elseif ($status === 429) {
            $this->monitor->record($request, 'rate.limited', SecurityEvent::LOW, 'Too many tries: held back by a limit', actor: $user, guard: $guard);
        }
    }

    /**
     * Who is signed in, without starting anything: only a guard that has
     * already found its user is asked.
     *
     * @return array{0: ?string, 1: mixed}
     */
    private function signedIn(): array
    {
        foreach (['web', 'staff', 'student', 'guardian'] as $guard) {
            if (Auth::guard($guard)->hasUser()) {
                return [$guard, Auth::guard($guard)->user()];
            }
        }

        return [null, null];
    }

    private function refuse(string $message = 'This request was refused.'): Response
    {
        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Access blocked</title>'
            .'<style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:24px}main{max-width:420px;text-align:center}h1{font-size:20px}p{color:#475569;line-height:1.5}</style></head>'
            .'<body><main><h1>Access blocked</h1><p>'.e($message).'</p><p>If you think this is a mistake, contact your school or AkademicNest support.</p></main></body></html>';

        return response($html, 403)->header('Cache-Control', 'no-store');
    }
}
