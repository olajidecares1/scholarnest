<?php

namespace App\Models;

use App\Support\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A private note kept by one AkademicNest Team member. Title and body are
 * encrypted with the application key, so they are unreadable in the database
 * or a backup; searching therefore happens on the page, not in SQL.
 */
class AdminNote extends Model
{
    use HasUuidRouteKey;

    public const MAX_BODY = 20000;

    public const MAX_TITLE = 150;

    protected $fillable = ['user_id', 'title', 'body', 'is_pinned'];

    protected function casts(): array
    {
        return [
            'title' => 'encrypted',
            'body' => 'encrypted',
            'is_pinned' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** $user's notes, pinned first, then the most recently edited. */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id)->orderByDesc('is_pinned')->orderByDesc('updated_at')->orderByDesc('id');
    }
}
