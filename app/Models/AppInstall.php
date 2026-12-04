<?php

namespace App\Models;

use App\Enums\PortalApp;
use Illuminate\Database\Eloquent\Model;

/**
 * A portal opened as an installed app, by one account, on one kind of device.
 *
 * See the migration for why this exists. Read by the Install button only, and
 * only for the account signed in, so it says nothing to anybody else.
 */
class AppInstall extends Model
{
    /**
     * After this long without the installed app being opened, it is no longer
     * claimed as installed: it was most likely removed.
     */
    public const FORGET_AFTER_DAYS = 60;

    protected $fillable = ['school_id', 'portal', 'owner_type', 'owner_id', 'device', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    /**
     * The devices this account has recently opened this portal's app on.
     *
     * @return list<string>
     */
    public static function devicesFor(Model $owner, PortalApp $app): array
    {
        return static::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey())
            ->where('portal', $app->value)
            ->where('last_seen_at', '>=', now()->subDays(self::FORGET_AFTER_DAYS))
            ->pluck('device')
            ->all();
    }
}
