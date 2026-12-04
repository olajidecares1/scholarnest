<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use MaxMind\Db\Reader;
use Throwable;

/**
 * Roughly where an internet address is, and whose network it is on: "Ikeja,
 * Lagos, Nigeria · MTN Nigeria".
 *
 * From MaxMind's free GeoLite2 databases, read on this server, so no address
 * is sent anywhere. Fetched by `php artisan security:geoip-update` (see that
 * command for the account it needs). Without them, nothing is shown.
 *
 * Approximate by nature: on mobile data the city is often the network's, not
 * the person's, and a VPN puts them wherever the VPN is.
 */
class IpLocation
{
    /** @var array<string, Reader|false> */
    private array $readers = [];

    public static function directory(): string
    {
        return (string) (config('security.geoip_path') ?: storage_path('app/geoip'));
    }

    public static function available(): bool
    {
        return is_file(self::directory().'/GeoLite2-City.mmdb');
    }

    /**
     * @return array{city: ?string, region: ?string, country: ?string, country_code: ?string, network: ?string, label: ?string}|null
     */
    public function lookup(?string $ip): ?array
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || ! self::available()) {
            return null;
        }

        return Cache::remember('security:geo:'.$ip, now()->addDays(7), function () use ($ip) {
            try {
                $city = $this->reader('GeoLite2-City')?->get($ip) ?? [];
                $asn = $this->reader('GeoLite2-ASN')?->get($ip) ?? [];
            } catch (Throwable $e) {
                Log::warning('Address location lookup failed.', ['exception' => $e->getMessage()]);

                return null;
            }

            $place = [
                'city' => $city['city']['names']['en'] ?? null,
                'region' => $city['subdivisions'][0]['names']['en'] ?? null,
                'country' => $city['country']['names']['en'] ?? null,
                'country_code' => $city['country']['iso_code'] ?? null,
                'network' => $asn['autonomous_system_organization'] ?? null,
            ];

            $where = implode(', ', array_values(array_unique(array_filter([$place['city'], $place['region'], $place['country']]))));
            $label = implode(' · ', array_filter([$where ?: null, $place['network']]));

            return $place + ['label' => $label === '' ? null : mb_substr($label, 0, 160)];
        });
    }

    private function reader(string $name): ?Reader
    {
        if (! array_key_exists($name, $this->readers)) {
            $path = self::directory()."/{$name}.mmdb";
            self::loadReader();
            $this->readers[$name] = is_file($path) ? new Reader($path) : false;
        }

        return $this->readers[$name] ?: null;
    }

    /**
     * MaxMind's reader is kept in lib/maxmind-db (see its README), outside
     * Composer, so its files are loaded here when first needed.
     */
    private static function loadReader(): void
    {
        if (class_exists(Reader::class, false)) {
            return;
        }

        $base = base_path('lib/maxmind-db/src/MaxMind/Db');

        foreach (['Reader/InvalidDatabaseException', 'Reader/UnsupportedPlatformException', 'Reader/Util', 'Reader/Decoder', 'Reader/Metadata', 'Reader'] as $file) {
            require_once "{$base}/{$file}.php";
        }
    }
}
