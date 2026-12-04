<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One suspicious thing that happened, for the Super Admin's Security page.
 * See App\Services\Security\SecurityMonitor.
 */
class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    public const LOW = 'low';

    public const MEDIUM = 'medium';

    public const HIGH = 'high';

    /** What each type is called on the Security page. */
    public const TYPES = [
        'login.failed' => 'Failed sign-in',
        'login.guessing' => 'Password guessing',
        'account.locked' => 'Account locked',
        'pin.failed' => 'Wrong result PIN',
        'pin.guessing' => 'Result PIN guessing',
        'access.denied' => 'Tried a page not allowed',
        'rate.limited' => 'Too many tries',
        'attack.tool' => 'Hacking tool',
        'attack.scan' => 'Scanner',
        'attack.injection' => 'Break-in code',
        'probe.not_found' => 'Probing missing pages',
        'flood' => 'Request flood',
        'superadmin.new_device' => 'Super Admin on a new device',
        'sensitive.change' => 'Sensitive change',
        'ip.blocked' => 'Address blocked',
    ];

    protected $fillable = [
        'type', 'severity', 'summary', 'ip_address', 'user_agent', 'device', 'location', 'method', 'path',
        'guard', 'actor_type', 'actor_id', 'actor_name', 'school_id', 'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
