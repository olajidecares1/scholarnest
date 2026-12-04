# MaxMind DB Reader (vendored)

The pure-PHP reader for MaxMind's `.mmdb` databases, from
https://github.com/maxmind/MaxMind-DB-Reader-php (commit in `VERSION`),
under the Apache License 2.0 (`LICENSE`). Unchanged.

Used by `App\Services\Security\IpLocation` to turn an internet address into
an approximate place and network for the Super Admin's Security page. Kept
here rather than installed with Composer so it adds nothing to the install;
the databases themselves are fetched by `php artisan security:geoip-update`.
