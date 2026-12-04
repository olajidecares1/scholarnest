<?php

namespace App\Listeners;

use App\Enums\UserRole;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Security\SecurityMonitor;
use Illuminate\Auth\Events\Login;

/**
 * A Super Admin signing in from a device or address not seen in the last 90
 * days: someone else with the password would look exactly like this.
 */
class WatchSuperAdminSignIn
{
    public function __construct(private readonly SecurityMonitor $monitor) {}

    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User || $event->user->role !== UserRole::SuperAdmin) {
            return;
        }

        $request = request();
        $device = sha1(SecurityMonitor::clientIp($request).'|'.$this->browser((string) $request->userAgent()));

        $known = SecurityEvent::query()
            ->whereIn('type', ['superadmin.new_device', 'superadmin.sign_in'])
            ->where('actor_type', $event->user->getMorphClass())
            ->where('actor_id', $event->user->id)
            ->where('created_at', '>=', now()->subDays(90))
            ->get(['details'])
            ->contains(fn (SecurityEvent $seen) => ($seen->details['fingerprint'] ?? null) === $device);

        if ($known) {
            return;
        }

        $this->monitor->record(
            $request,
            'superadmin.new_device',
            SecurityEvent::HIGH,
            "{$event->user->name} signed in to the Super Admin from a new device or address",
            ['fingerprint' => $device, 'browser' => $this->browser((string) $request->userAgent())],
            $event->user,
            'web',
        );
    }

    /** The browser and system, without version numbers that change weekly. */
    private function browser(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'CriOS') || str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'FxiOS') || str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Other browser',
        };

        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'other system',
        };

        return "{$browser} on {$system}";
    }
}
