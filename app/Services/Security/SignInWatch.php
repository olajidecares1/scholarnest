<?php

namespace App\Services\Security;

use App\Models\SecurityEvent;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Failed sign-ins in every portal (Super Admin, School Admin, teacher, pupil,
 * parent): each recorded; many from one address blocks the address; many on
 * one account locks the account for a while, wherever they come from. See
 * config('security.limits.login_per_*').
 *
 * Called from App\Listeners\RecordFailedSignIn and RefuseLockedAccount.
 */
class SignInWatch
{
    public function __construct(private readonly SecurityMonitor $monitor) {}

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function failed(Request $request, string $guard, array $credentials, ?Authenticatable $user): void
    {
        $account = $this->account($guard, $credentials);
        $who = $this->shown($credentials);
        $actor = $user instanceof Model ? $user : null;
        $schoolId = isset($credentials['school_id']) ? (int) $credentials['school_id'] : null;

        $this->monitor->record($request, 'login.failed', SecurityEvent::LOW, "Failed sign-in for {$who}", ['portal' => $guard], $actor, $guard, $schoolId);

        $perIp = config('security.limits.login_per_ip');

        if ($this->monitor->strike($request, 'login', $perIp['attempts'], $perIp['minutes'], $perIp['block_minutes'], 'Password guessing')) {
            $this->monitor->record($request, 'login.guessing', SecurityEvent::HIGH, "{$perIp['attempts']} failed sign-ins in {$perIp['minutes']} minutes from one address", ['portal' => $guard], $actor, $guard, $schoolId);
        }

        $perAccount = config('security.limits.login_per_account');

        if ($this->monitor->count("security:account-fails:{$account}", $perAccount['minutes']) >= $perAccount['attempts']) {
            Cache::forget("security:account-fails:{$account}");
            Cache::put("security:account-locked:{$account}", now()->addMinutes($perAccount['lock_minutes'])->getTimestamp(), now()->addMinutes($perAccount['lock_minutes']));

            $this->monitor->record($request, 'account.locked', SecurityEvent::MEDIUM, "Locked {$who} for {$perAccount['lock_minutes']} minutes after {$perAccount['attempts']} failed sign-ins", ['portal' => $guard], $actor, $guard, $schoolId);
        }
    }

    /**
     * Refuse a sign-in to a locked account, before the password is checked.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws ValidationException
     */
    public function refuseIfLocked(string $guard, array $credentials): void
    {
        $until = Cache::get('security:account-locked:'.$this->account($guard, $credentials));

        if ($until === null || $until <= now()->getTimestamp()) {
            return;
        }

        $minutes = max(1, (int) ceil(($until - now()->getTimestamp()) / 60));

        throw ValidationException::withMessages([
            'login' => "This account is locked for {$minutes} more minute(s) after too many failed sign-ins. Try again later, or reset your password.",
        ]);
    }

    /**
     * One account, whichever portal: the guard, the school and what was
     * typed to name it (email, admission number, staff ID), never the
     * password.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function account(string $guard, array $credentials): string
    {
        $named = collect($credentials)
            ->except(['password'])
            ->map(fn ($value) => is_scalar($value) ? mb_strtolower(trim((string) $value)) : '')
            ->sortKeys()
            ->implode('|');

        return sha1($guard.'|'.$named);
    }

    /** What was typed to name the account, for the event: never the password. */
    private function shown(array $credentials): string
    {
        $name = collect($credentials)->except(['password', 'school_id'])->filter(fn ($value) => is_scalar($value))->first();

        return $name === null ? 'an unknown account' : mb_substr((string) $name, 0, 80);
    }
}
