<?php

namespace App\Console\Commands;

use App\Services\Security\IpLocation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use PharData;
use Throwable;

/**
 * Fetch MaxMind's free GeoLite2 City and ASN databases, which
 * App\Services\Security\IpLocation reads to put an approximate place and
 * network beside each address on the Security page.
 *
 * Needs a free MaxMind account (https://www.maxmind.com/en/geolite2/signup):
 * MAXMIND_ACCOUNT_ID and MAXMIND_LICENSE_KEY in Laravel Cloud's environment
 * variables, and this command in the build commands, so every deploy carries
 * fresh copies. Without the account it does nothing and says so.
 */
class SecurityGeoipUpdateCommand extends Command
{
    protected $signature = 'security:geoip-update';

    protected $description = 'Download the GeoLite2 City and ASN databases for address locations on the Security page';

    private const EDITIONS = ['GeoLite2-City', 'GeoLite2-ASN'];

    public function handle(): int
    {
        $account = (string) config('services.maxmind.account_id');
        $key = (string) config('services.maxmind.license_key');

        if ($account === '' || $key === '') {
            $this->warn('No MaxMind account set (MAXMIND_ACCOUNT_ID, MAXMIND_LICENSE_KEY): address locations stay off.');

            return self::SUCCESS;
        }

        $directory = IpLocation::directory();
        is_dir($directory) || mkdir($directory, 0755, true);

        foreach (self::EDITIONS as $edition) {
            $archive = "{$directory}/{$edition}.tar.gz";

            try {
                $response = Http::withBasicAuth($account, $key)
                    ->timeout(120)
                    ->sink($archive)
                    ->get("https://download.maxmind.com/geoip/databases/{$edition}/download", ['suffix' => 'tar.gz']);

                if (! $response->successful()) {
                    @unlink($archive);
                    $this->error("{$edition}: MaxMind answered {$response->status()}. Check the account ID and licence key.");

                    return self::FAILURE;
                }

                $this->extract($archive, $edition, $directory);
            } catch (Throwable $e) {
                @unlink($archive);
                $this->error("{$edition}: {$e->getMessage()}");

                return self::FAILURE;
            }

            $this->info("{$edition}: updated.");
        }

        return self::SUCCESS;
    }

    /** The .mmdb from inside the archive, put in place in one step. */
    private function extract(string $archive, string $edition, string $directory): void
    {
        $tar = "{$directory}/{$edition}.tar";
        @unlink($tar);

        (new PharData($archive))->decompress();
        $phar = new PharData($tar);

        foreach (new \RecursiveIteratorIterator($phar) as $file) {
            if (str_ends_with($file->getFilename(), '.mmdb')) {
                copy($file->getPathname(), "{$directory}/{$edition}.mmdb.new");
                rename("{$directory}/{$edition}.mmdb.new", "{$directory}/{$edition}.mmdb");
            }
        }

        unset($phar);
        @unlink($tar);
        @unlink($archive);
    }
}
