<?php

namespace App\Console\Commands;

use App\Services\Security\IpLocation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use PharData;
use RuntimeException;
use Throwable;

/**
 * Fetch the address-location databases that App\Services\Security\IpLocation
 * reads to put an approximate place and network beside each address on the
 * Security page.
 *
 * Two sources, no setup needed for the first:
 *
 * - DB-IP's free "Lite" databases (https://db-ip.com, CC BY 4.0): no account
 *   or key, updated monthly. Used unless a MaxMind account is set.
 * - MaxMind's free GeoLite2 databases, when MAXMIND_ACCOUNT_ID and
 *   MAXMIND_LICENSE_KEY are set. Optional; slightly better in some countries.
 *
 * It runs by itself during a production build: composer.json's
 * post-install-cmd calls it with --build, which does the work only when
 * Composer is installing without dev packages (COMPOSER_DEV_MODE=0, as a
 * production build does) or on Laravel Cloud, and never fails the build. So
 * every deploy carries fresh copies and no build command has to be added.
 *
 * Every download goes over HTTPS to a fixed address, is unpacked to a
 * temporary file, and is opened as a database before it replaces the old one:
 * a broken or tampered download is thrown away, never put in place.
 */
class SecurityGeoipUpdateCommand extends Command
{
    protected $signature = 'security:geoip-update
        {--build : Run as part of a build: only for production installs, and never fail}';

    protected $description = 'Download the address-location databases (DB-IP Lite, or MaxMind GeoLite2 with an account) for the Security page';

    private const MAXMIND_EDITIONS = ['GeoLite2-City', 'GeoLite2-ASN'];

    /** Local file name => DB-IP's name for it. */
    private const DBIP_EDITIONS = ['dbip-city-lite' => 'dbip-city-lite', 'dbip-asn-lite' => 'dbip-asn-lite'];

    public function handle(): int
    {
        $build = (bool) $this->option('build');

        if ($build && ! self::isProductionBuild()) {
            return self::SUCCESS;
        }

        @set_time_limit(600);

        try {
            $this->fetch();
        } catch (Throwable $e) {
            $this->error('Address locations not updated: '.$e->getMessage());

            // A build must never fail over locations: the site works without them.
            return $build ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** Composer installing without dev packages, or a Laravel Cloud build. */
    public static function isProductionBuild(): bool
    {
        return getenv('COMPOSER_DEV_MODE') === '0' || laravel_cloud();
    }

    private function fetch(): void
    {
        $directory = IpLocation::directory();
        is_dir($directory) || mkdir($directory, 0755, true);

        $account = (string) config('services.maxmind.account_id');
        $key = (string) config('services.maxmind.license_key');

        if ($account !== '' && $key !== '') {
            foreach (self::MAXMIND_EDITIONS as $edition) {
                $this->fetchMaxMind($edition, $account, $key, $directory);
                $this->info("{$edition}: updated.");
            }

            return;
        }

        foreach (self::DBIP_EDITIONS as $file => $edition) {
            $this->fetchDbIp($file, $edition, $directory);
            $this->info("{$file}: updated (IP Geolocation by DB-IP).");
        }
    }

    /**
     * DB-IP names each month's file by its month, and a new month's file can
     * appear a day or two late, so last month's is tried when this month's
     * is not out yet.
     */
    private function fetchDbIp(string $file, string $edition, string $directory): void
    {
        $download = "{$directory}/{$file}.mmdb.gz";
        $lastStatus = null;

        foreach ([now('UTC'), now('UTC')->startOfMonth()->subMonth()] as $month) {
            $response = Http::timeout(300)
                ->connectTimeout(20)
                ->withOptions(['allow_redirects' => ['protocols' => ['https']]])
                ->sink($download)
                ->get("https://download.db-ip.com/free/{$edition}-{$month->format('Y-m')}.mmdb.gz");

            if ($response->successful()) {
                $this->install($this->gunzip($download), "{$directory}/{$file}.mmdb");

                return;
            }

            $lastStatus = $response->status();
            @unlink($download);
        }

        throw new RuntimeException("{$file}: DB-IP answered {$lastStatus}.");
    }

    private function fetchMaxMind(string $edition, string $account, string $key, string $directory): void
    {
        $archive = "{$directory}/{$edition}.tar.gz";

        try {
            $response = Http::withBasicAuth($account, $key)
                ->timeout(300)
                ->connectTimeout(20)
                ->sink($archive)
                ->get("https://download.maxmind.com/geoip/databases/{$edition}/download", ['suffix' => 'tar.gz']);

            if (! $response->successful()) {
                throw new RuntimeException("{$edition}: MaxMind answered {$response->status()}. Check the account ID and licence key.");
            }

            $this->install($this->untar($archive, $edition, $directory), "{$directory}/{$edition}.mmdb");
        } finally {
            @unlink($archive);
        }
    }

    /** The .gz unpacked a piece at a time, so a large file never sits in memory. */
    private function gunzip(string $gz): string
    {
        $target = substr($gz, 0, -3).'.new';
        $in = gzopen($gz, 'rb');
        $out = fopen($target, 'wb');

        if ($in === false || $out === false) {
            @unlink($gz);
            throw new RuntimeException('Could not unpack the download.');
        }

        try {
            while (! gzeof($in)) {
                $chunk = gzread($in, 1 << 20);

                if ($chunk === false) {
                    throw new RuntimeException('The download is damaged.');
                }

                fwrite($out, $chunk);
            }
        } finally {
            gzclose($in);
            fclose($out);
            @unlink($gz);
        }

        return $target;
    }

    /** The .mmdb from inside MaxMind's archive. */
    private function untar(string $archive, string $edition, string $directory): string
    {
        $tar = "{$directory}/{$edition}.tar";
        $target = "{$directory}/{$edition}.mmdb.new";
        @unlink($tar);

        try {
            (new PharData($archive))->decompress();
            $phar = new PharData($tar);

            foreach (new \RecursiveIteratorIterator($phar) as $file) {
                if (str_ends_with($file->getFilename(), '.mmdb')) {
                    copy($file->getPathname(), $target);
                }
            }

            unset($phar);
        } finally {
            @unlink($tar);
        }

        if (! is_file($target)) {
            throw new RuntimeException("{$edition}: no database in MaxMind's archive.");
        }

        return $target;
    }

    /**
     * Put the new database in place in one step, but only once it has been
     * opened and read as a database.
     */
    private function install(string $new, string $final): void
    {
        try {
            IpLocation::loadReader();
            $reader = new Reader($new);
            $type = $reader->metadata()->databaseType;
            $reader->close();
        } catch (Throwable $e) {
            @unlink($new);
            throw new RuntimeException('The download is not a location database: '.$e->getMessage());
        }

        if (! is_string($type) || $type === '') {
            @unlink($new);
            throw new RuntimeException('The download is not a location database.');
        }

        @chmod($new, 0644);
        rename($new, $final);
    }
}
