<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use App\Services\Security\DeviceDetector;
use App\Services\Security\IpLocation;
use App\Services\Security\SecurityMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The Security page: suspicious activity across every school and portal, the
 * addresses blocked for it, and blocking or unblocking by hand. See
 * App\Services\Security\SecurityMonitor.
 */
class SecurityController extends Controller
{
    /** Block lengths offered by hand, in minutes; null is for good. */
    private const DURATIONS = ['60' => '1 hour', '1440' => '24 hours', '10080' => '7 days', '43200' => '30 days', 'forever' => 'Permanently'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(SecurityEvent::TYPES))],
            'severity' => ['nullable', Rule::in([SecurityEvent::LOW, SecurityEvent::MEDIUM, SecurityEvent::HIGH])],
            'search' => ['nullable', 'string', 'max:100'],
            'days' => ['nullable', 'integer', Rule::in([1, 7, 30, 90])],
        ]);

        $days = (int) ($filters['days'] ?? 7);

        $events = SecurityEvent::query()
            ->with('school:id,name')
            ->where('created_at', '>=', now()->subDays($days))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($filters['severity'] ?? null, fn ($query, $severity) => $query->where('severity', $severity))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('ip_address', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('actor_name', 'like', $like)->orWhere('path', 'like', $like)->orWhere('device', 'like', $like)->orWhere('location', 'like', $like));
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $day = SecurityEvent::query()->where('created_at', '>=', now()->subDay());

        return view('super-admin.security.index', [
            'events' => $events,
            'filters' => $filters + ['days' => $days],
            'blocked' => BlockedIp::query()->active()->with('blocker:id,name')->latest('updated_at')->get(),
            'stats' => [
                'events' => (clone $day)->count(),
                'serious' => (clone $day)->where('severity', SecurityEvent::HIGH)->count(),
                'failed_sign_ins' => (clone $day)->where('type', 'login.failed')->count(),
                'blocked_now' => BlockedIp::query()->active()->count(),
                'locked' => (clone $day)->where('type', 'account.locked')->count(),
            ],
            'yourAddress' => SecurityMonitor::clientIp($request),
            'yourDevice' => DeviceDetector::from($request)['label'],
            'yourLocation' => app(IpLocation::class)->lookup(SecurityMonitor::clientIp($request))['label'] ?? null,
            'locationsOn' => IpLocation::available(),
            'locationCredit' => IpLocation::attribution(),
            'yourAddressBlockable' => SecurityMonitor::canBlock(SecurityMonitor::clientIp($request)),
            'blockingOn' => (bool) config('security.blocking', true),
            'durations' => self::DURATIONS,
        ]);
    }

    public function block(Request $request, SecurityMonitor $monitor): RedirectResponse
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'ip'],
            'duration' => ['required', Rule::in(array_keys(self::DURATIONS))],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $ip = $validated['ip_address'];

        if ($ip === SecurityMonitor::clientIp($request)) {
            return back()->withErrors(['ip_address' => 'That is your own address: blocking it would lock you out.'])->withInput();
        }

        if (! SecurityMonitor::canBlock($ip)) {
            return back()->withErrors(['ip_address' => 'That address cannot be blocked: it is a private or shared address, or on the allowlist.'])->withInput();
        }

        $minutes = $validated['duration'] === 'forever' ? null : (int) $validated['duration'];
        $reason = $validated['reason'] ?: 'Blocked by '.$request->user()->name;

        $monitor->block($ip, $minutes, $reason, by: $request->user());

        AuditLog::record('security.ip_blocked', "Blocked {$ip} ({$this->lengthOf($validated['duration'])}): {$reason}");

        return back()->with('status', "{$ip} is blocked ({$this->lengthOf($validated['duration'])}).");
    }

    public function unblock(Request $request, BlockedIp $blockedIp, SecurityMonitor $monitor): RedirectResponse
    {
        $ip = $blockedIp->ip_address;
        $monitor->unblock($ip);

        AuditLog::record('security.ip_unblocked', "Unblocked {$ip}.");

        return back()->with('status', "{$ip} is unblocked.");
    }

    private function lengthOf(string $duration): string
    {
        return mb_strtolower(self::DURATIONS[$duration]);
    }
}
