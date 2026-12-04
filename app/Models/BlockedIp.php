<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An internet address turned away from the whole website, until
 * blocked_until, or for good when that is empty. See
 * App\Services\Security\SecurityMonitor.
 */
class BlockedIp extends Model
{
    protected $fillable = ['ip_address', 'reason', 'blocked_until', 'times_blocked', 'blocked_by'];

    protected function casts(): array
    {
        return ['blocked_until' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('blocked_until')->orWhere('blocked_until', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->blocked_until === null || $this->blocked_until->isFuture();
    }

    /** @return BelongsTo<User, $this> */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }
}
