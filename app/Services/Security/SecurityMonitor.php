<?php

namespace App\Services\Security;

use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use App\Services\TeamNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Suspicious activity: recorded for the Super Admin's Security page, counted,
 * and, past a limit, the address behind it blocked from the whole website.
 *
 * What is watched, and where it is caught:
 *
 *   Firewall (middleware): blocked addresses, hacking tools, scanner
 *   addresses, break-in code in a link, floods, probing for missing pages,
 *   pages a signed-in person is refused.
 *   Sign-in listeners: failed sign-ins in every portal, password guessing,
 *   account locks, a Super Admin on a new device.
 *   CheckResultController: wrong result PINs.
 *   AuditLog: team, role and permission changes.
 *
 * NEVER blocks an address it cannot tell is one visitor's (see canBlock()):
 * behind a proxy that hides the visitor, the address is the proxy's, shared
 * by everyone, and blocking it would close the website. Those events are
 * still recorded.
 */
class SecurityMonitor
{
    /** Cloudflare's edge, which some hosting sits behind. */
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    private const BLOCKLIST_CACHE = 'security:blocklist';

    /**
     * The visitor's own address: Cloudflare's CF-Connecting-IP when the
     * request reached us through Cloudflare (who sets it, so it cannot be
     * forged through them), the forwarded address otherwise.
     */
    public static function clientIp(Request $request): ?string
    {
        $ip = $request->ip();

        if ($ip !== null && IpUtils::checkIp($ip, self::CLOUDFLARE)) {
            $forwarded = (string) $request->header('CF-Connecting-IP');

            if (filter_var($forwarded, FILTER_VALIDATE_IP)) {
                return $forwarded;
            }
        }

        return $ip;
    }

    /**
     * Whether an address may be blocked: a public address that is not a
     * proxy's, not on the allowlist, with blocking switched on.
     */
    public static function canBlock(?string $ip): bool
    {
        return $ip !== null
            && (bool) config('security.blocking', true)
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && ! IpUtils::checkIp($ip, self::CLOUDFLARE)
            && ! in_array($ip, (array) config('security.allowlist', []), true);
    }

    /**
     * Record one event. Never throws: a monitor that broke the page it was
     * watching would be worse than none.
     *
     * @param  array<string, mixed>  $details
     */
    public function record(
        ?Request $request,
        string $type,
        string $severity,
        string $summary,
        array $details = [],
        ?Model $actor = null,
        ?string $guard = null,
        ?int $schoolId = null,
    ): ?SecurityEvent {
        try {
            $ip = $request ? self::clientIp($request) : null;
            $device = $request ? DeviceDetector::from($request) : null;
            $place = app(IpLocation::class)->lookup($ip);

            if ($device !== null) {
                $details['device'] = array_filter($device, fn ($value) => $value !== null);
            }

            if ($place !== null) {
                $details['location'] = array_filter($place, fn ($value) => $value !== null);
            }

            $event = SecurityEvent::create([
                'type' => $type,
                'severity' => $severity,
                'summary' => mb_substr($summary, 0, 255),
                'ip_address' => $ip,
                'user_agent' => $request?->userAgent() ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'device' => $device['label'] ?? null,
                'location' => $place['label'] ?? null,
                'method' => $request?->method(),
                'path' => $request ? mb_substr('/'.ltrim($request->path(), '/'), 0, 255) : null,
                'guard' => $guard,
                'actor_type' => $actor?->getMorphClass(),
                'actor_id' => $actor?->getKey(),
                'actor_name' => $actor ? mb_substr($this->nameOf($actor), 0, 150) : null,
                'school_id' => $schoolId ?? ($actor?->getAttribute('school_id') ?: null),
                'details' => $details === [] ? null : $details,
            ]);
        } catch (Throwable $e) {
            Log::warning('Security event not recorded.', ['type' => $type, 'exception' => $e->getMessage()]);

            return null;
        }

        if ($severity === SecurityEvent::HIGH) {
            $this->alert($event);
        }

        return $event;
    }

    /**
     * Count one more of something from this address; at the limit, block it.
     * Returns whether this hit blocked the address.
     */
    public function strike(Request $request, string $bucket, int $limit, int $minutes, int $blockMinutes, string $reason): bool
    {
        $ip = self::clientIp($request);

        if ($ip === null) {
            return false;
        }

        $count = $this->count("security:strike:{$bucket}:{$ip}", $minutes);

        if ($count < $limit) {
            return false;
        }

        Cache::forget("security:strike:{$bucket}:{$ip}");

        return $this->block($ip, $blockMinutes, $reason, request: $request) !== null;
    }

    /**
     * Count something in a window, returning the count so far.
     */
    public function count(string $key, int $minutes): int
    {
        Cache::add($key, 0, now()->addMinutes($minutes));

        return (int) Cache::increment($key);
    }

    /**
     * Block an address. A block that comes back is twice as long each time,
     * up to config('security.max_block_days'). Null minutes: for good.
     * Returns null when the address may not be blocked (canBlock()).
     */
    public function block(string $ip, ?int $minutes, string $reason, ?User $by = null, ?Request $request = null): ?BlockedIp
    {
        if (! self::canBlock($ip)) {
            return null;
        }

        $existing = BlockedIp::where('ip_address', $ip)->first();
        $times = $existing ? $existing->times_blocked + 1 : 1;

        if ($minutes !== null && $by === null) {
            $minutes = min($minutes * (2 ** ($times - 1)), (int) config('security.max_block_days', 30) * 24 * 60);
        }

        $blocked = BlockedIp::updateOrCreate(['ip_address' => $ip], [
            'reason' => mb_substr($reason, 0, 255),
            'blocked_until' => $minutes === null ? null : now()->addMinutes($minutes),
            'times_blocked' => $times,
            'blocked_by' => $by?->id,
        ]);

        Cache::forget(self::BLOCKLIST_CACHE);

        if ($by === null) {
            $this->record($request, 'ip.blocked', SecurityEvent::HIGH, "Blocked {$ip}: {$reason}", [
                'blocked_ip' => $ip,
                'until' => $blocked->blocked_until?->toIso8601String(),
                'times_blocked' => $times,
            ]);
        }

        return $blocked;
    }

    public function unblock(string $ip): void
    {
        BlockedIp::where('ip_address', $ip)->delete();
        Cache::forget(self::BLOCKLIST_CACHE);
    }

    /**
     * Whether an address is blocked now. The list is read once a minute, not
     * on every request.
     */
    public function isBlocked(?string $ip): bool
    {
        if ($ip === null || ! self::canBlock($ip)) {
            return false;
        }

        $list = Cache::remember(self::BLOCKLIST_CACHE, now()->addMinute(), fn () => BlockedIp::query()
            ->active()
            ->get(['ip_address', 'blocked_until'])
            ->mapWithKeys(fn (BlockedIp $block) => [$block->ip_address => $block->blocked_until?->getTimestamp()])
            ->all());

        if (! array_key_exists($ip, $list)) {
            return false;
        }

        return $list[$ip] === null || $list[$ip] > now()->getTimestamp();
    }

    /**
     * Email the AkademicNest Team about something serious: at most one email
     * per kind of event every half hour, so an attack does not bury them.
     */
    private function alert(SecurityEvent $event): void
    {
        try {
            app(TeamNotifier::class)->once(
                'security:'.$event->type.':'.intdiv(now()->getTimestamp(), 1800),
                new SecurityAlertNotification($event),
            );
        } catch (Throwable $e) {
            Log::warning('Security alert not sent.', ['event' => $event->id, 'exception' => $e->getMessage()]);
        }
    }

    private function nameOf(Model $actor): string
    {
        if (method_exists($actor, 'fullName')) {
            return (string) $actor->fullName();
        }

        return (string) ($actor->getAttribute('name') ?? $actor->getAttribute('email') ?? class_basename($actor).' #'.$actor->getKey());
    }
}
