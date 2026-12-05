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
 * From free databases read on this server, so no address is sent anywhere:
 * DB-IP's Lite databases (no account needed, CC BY 4.0, so pages that show a
 * place credit DB-IP, see attribution()), or MaxMind's GeoLite2 when an
 * account is set. Fetched by `php artisan security:geoip-update`, which runs
 * by itself in every production build. Without them, nothing is shown.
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

    /** Each kind of database, best first: MaxMind's when there, else DB-IP's. */
    private const FILES = [
        'city' => ['GeoLite2-City', 'dbip-city-lite'],
        'asn' => ['GeoLite2-ASN', 'dbip-asn-lite'],
    ];

    public static function available(): bool
    {
        return self::file('city') !== null;
    }

    /** 'maxmind', 'dbip', or null when locations are off. */
    public static function source(): ?string
    {
        return match (self::file('city')) {
            null => null,
            'GeoLite2-City' => 'maxmind',
            default => 'dbip',
        };
    }

    /**
     * The credit DB-IP's licence asks for on pages that show its places, or
     * null when the places are not DB-IP's.
     *
     * @return array{text: string, url: string}|null
     */
    public static function attribution(): ?array
    {
        return self::source() === 'dbip'
            ? ['text' => 'IP Geolocation by DB-IP', 'url' => 'https://db-ip.com']
            : null;
    }

    private static function file(string $kind): ?string
    {
        foreach (self::FILES[$kind] as $name) {
            if (is_file(self::directory()."/{$name}.mmdb")) {
                return $name;
            }
        }

        return null;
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
                $city = $this->reader('city')?->get($ip) ?? [];
                $asn = $this->reader('asn')?->get($ip) ?? [];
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

    private function reader(string $kind): ?Reader
    {
        if (! array_key_exists($kind, $this->readers)) {
            $name = self::file($kind);
            self::loadReader();
            $this->readers[$kind] = $name !== null ? new Reader(self::directory()."/{$name}.mmdb") : false;
        }

        return $this->readers[$kind] ?: null;
    }

    /**
     * MaxMind's reader is kept in lib/maxmind-db (see its README), outside
     * Composer, so its files are loaded here when first needed.
     */
    public static function loadReader(): void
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
