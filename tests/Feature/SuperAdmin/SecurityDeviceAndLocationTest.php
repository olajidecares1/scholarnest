<?php

use App\Enums\UserRole;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Security\DeviceDetector;
use App\Services\Security\IpLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * What a suspicious visitor was using (phone brand and model where the phone
 * shares it) and roughly where they were (from their address), on the
 * Security page. Locations come from MaxMind's test databases here
 * (tests/Fixtures/geoip): London, Telstra and so on are their fake data.
 */
beforeEach(function () {
    Cache::flush();
    config(['security.geoip_path' => base_path('tests/Fixtures/geoip')]);
    app()->forgetInstance(IpLocation::class);
});

function deviceOf(string $agent, array $hints = []): string
{
    $request = Request::create('/', 'GET', server: ['HTTP_USER_AGENT' => $agent]);

    foreach ($hints as $name => $value) {
        $request->headers->set($name, $value);
    }

    return DeviceDetector::from($request)['label'];
}

test('phones are named by brand and model where they say it', function (string $agent, array $hints, string $expected) {
    expect(deviceOf($agent, $hints))->toBe($expected);
})->with([
    'Samsung Internet names the model' => [
        'Mozilla/5.0 (Linux; Android 14; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0.0.0 Mobile Safari/537.36',
        [], 'Samsung Galaxy A54 5G (SM-A546B) · Android 14 · Samsung Internet',
    ],
    'Chrome shares the model when asked' => [
        'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        ['Sec-CH-UA-Model' => '"SM-S928B"', 'Sec-CH-UA-Platform-Version' => '"15.0.0"'], 'Samsung Galaxy S24 Ultra (SM-S928B) · Android 15 · Chrome',
    ],
    'an Infinix through Chrome' => [
        'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        ['Sec-CH-UA-Model' => '"Infinix X6831"', 'Sec-CH-UA-Platform-Version' => '"13.0.0"'], 'Infinix X6831 · Android 13 · Chrome',
    ],
    'the Phoenix browser on an Infinix' => [
        'Mozilla/5.0 (Linux; Android 12; Infinix X6816 Build/SP1A.210812.016; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/116.0.0.0 Mobile Safari/537.36 PHX/12.6',
        [], 'Infinix X6816 · Android 12 · Phoenix',
    ],
    'a Tecno Spark' => [
        'Mozilla/5.0 (Linux; Android 13; TECNO KJ5 Build/TP1A.220624.014) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
        [], 'Tecno Spark KJ5 · Android 13 · Chrome',
    ],
    'an unknown Samsung A still says its series' => [
        'Mozilla/5.0 (Linux; Android 14; SM-A999X) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
        [], 'Samsung Galaxy A series (SM-A999X) · Android 14 · Chrome',
    ],
    'Chrome without the model says so, and not the made-up Android 10' => [
        'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        [], 'Android phone (model not shared) · Android · Chrome',
    ],
    'an iPhone, whose model Apple hides' => [
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
        [], 'iPhone · iOS 18.1 · Safari (Apple hides which model)',
    ],
    'a computer' => [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        [], 'Computer · Windows 10/11 · Chrome',
    ],
    'a script' => ['python-requests/2.31.0', [], 'Script or bot (python-requests/2.31.0)'],
]);

test('every page asks Chrome for the phone model', function () {
    expect($this->get('/')->headers->get('Accept-CH'))->toBe('Sec-CH-UA-Model, Sec-CH-UA-Platform-Version');
});

test('an address is put roughly on the map, with its network', function () {
    expect(app(IpLocation::class)->lookup('81.2.69.142')['label'])->toBe('London, England, United Kingdom')
        ->and(app(IpLocation::class)->lookup('1.128.0.0')['network'])->toBe('Telstra Pty Ltd')
        ->and(app(IpLocation::class)->lookup('10.0.0.1'))->toBeNull();
});

test('each suspicious event records the device and roughly where it came from', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '81.2.69.142'])
        ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0.0.0 Mobile Safari/537.36')
        ->get('/.env');

    $event = SecurityEvent::where('type', 'attack.scan')->sole();
    expect($event->ip_address)->toBe('81.2.69.142')
        ->and($event->device)->toBe('Samsung Galaxy A54 5G (SM-A546B) · Android 14 · Samsung Internet')
        ->and($event->location)->toBe('London, England, United Kingdom')
        ->and($event->details['device']['brand'])->toBe('Samsung')
        ->and($event->details['location']['country_code'])->toBe('GB');

    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'admin_role_id' => null]);
    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1')
        ->withServerVariables(['REMOTE_ADDR' => '2.125.160.216'])
        ->actingAs($admin)->get(route('super-admin.security.index'))
        ->assertSee('Samsung Galaxy A54 5G (SM-A546B)')
        ->assertSee('London, England, United Kingdom')
        ->assertSee('iPhone · iOS 18.1 · Safari')
        ->assertSee('Boxford, England, United Kingdom')
        ->assertDontSee('Locations are off');

    // Searchable by phone and by place.
    $this->actingAs($admin)->get(route('super-admin.security.index', ['search' => 'Galaxy A54']))->assertSee('Scanner');
    $this->actingAs($admin)->get(route('super-admin.security.index', ['search' => 'London']))->assertSee('Scanner');
});

test('without the location databases the page says they come with the next deploy', function () {
    config(['security.geoip_path' => storage_path('framework/testing/no-geoip')]);
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'admin_role_id' => null]);

    $this->actingAs($admin)->get(route('super-admin.security.index'))
        ->assertSee('Locations are not on yet')
        ->assertSee('Nothing to set up')
        ->assertDontSee('MAXMIND_LICENSE_KEY');
    expect(app(IpLocation::class)->lookup('81.2.69.142'))->toBeNull();
});

test('the databases are fetched from MaxMind with the account in the environment', function () {
    $target = storage_path('framework/testing/geoip-'.uniqid());
    config(['security.geoip_path' => $target, 'services.maxmind.account_id' => '123456', 'services.maxmind.license_key' => 'secret']);

    // MaxMind's archive: a folder holding the .mmdb.
    $archives = [];
    foreach (['GeoLite2-City', 'GeoLite2-ASN'] as $edition) {
        $tar = sys_get_temp_dir()."/{$edition}-".uniqid().'.tar';
        $phar = new PharData($tar);
        $phar->addFile(base_path("tests/Fixtures/geoip/{$edition}.mmdb"), "{$edition}_20261201/{$edition}.mmdb");
        $phar->compress(Phar::GZ);
        $archives[$edition] = file_get_contents($tar.'.gz');
    }

    Http::fake([
        'download.maxmind.com/geoip/databases/GeoLite2-City/*' => Http::response($archives['GeoLite2-City']),
        'download.maxmind.com/geoip/databases/GeoLite2-ASN/*' => Http::response($archives['GeoLite2-ASN']),
    ]);

    $this->artisan('security:geoip-update')->assertSuccessful();

    expect(is_file("{$target}/GeoLite2-City.mmdb"))->toBeTrue()
        ->and(is_file("{$target}/GeoLite2-ASN.mmdb"))->toBeTrue();
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('123456:secret')));

    app()->forgetInstance(IpLocation::class);
    expect(app(IpLocation::class)->lookup('81.2.69.142')['city'])->toBe('London');

    array_map('unlink', glob("{$target}/*"));
    rmdir($target);
});

/** A file in DB-IP's format: their Lite databases are read like MaxMind's. */
function dbipDownload(string $edition): string
{
    return gzencode(file_get_contents(base_path("tests/Fixtures/geoip/{$edition}.mmdb")));
}

function freshGeoipDirectory(): string
{
    $target = storage_path('framework/testing/geoip-'.uniqid());
    config(['security.geoip_path' => $target, 'services.maxmind.account_id' => null, 'services.maxmind.license_key' => null]);
    app()->forgetInstance(IpLocation::class);

    return $target;
}

function removeGeoipDirectory(string $target): void
{
    array_map('unlink', glob("{$target}/*") ?: []);
    is_dir($target) && rmdir($target);
}

test('with no account at all, the free DB-IP databases are fetched, no key needed', function () {
    $target = freshGeoipDirectory();
    $month = now('UTC')->format('Y-m');

    Http::fake([
        "download.db-ip.com/free/dbip-city-lite-{$month}.mmdb.gz" => Http::response(dbipDownload('GeoLite2-City')),
        "download.db-ip.com/free/dbip-asn-lite-{$month}.mmdb.gz" => Http::response(dbipDownload('GeoLite2-ASN')),
    ]);

    $this->artisan('security:geoip-update')->assertSuccessful();

    expect(is_file("{$target}/dbip-city-lite.mmdb"))->toBeTrue()
        ->and(is_file("{$target}/dbip-asn-lite.mmdb"))->toBeTrue()
        ->and(glob("{$target}/*.gz"))->toBe([])
        ->and(glob("{$target}/*.new"))->toBe([]);
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://') && ! $request->hasHeader('Authorization'));

    expect(IpLocation::source())->toBe('dbip')
        ->and(IpLocation::attribution()['text'])->toBe('IP Geolocation by DB-IP')
        ->and(app(IpLocation::class)->lookup('81.2.69.142')['label'])->toBe('London, England, United Kingdom')
        ->and(app(IpLocation::class)->lookup('1.128.0.0')['network'])->toBe('Telstra Pty Ltd');

    // The Security page credits DB-IP, as its licence asks.
    $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'admin_role_id' => null]);
    $this->actingAs($admin)->get(route('super-admin.security.index'))
        ->assertSee('IP Geolocation by DB-IP')
        ->assertSee('https://db-ip.com', false)
        ->assertDontSee('Locations are not on yet');

    removeGeoipDirectory($target);
});

test('early in a month, before DB-IP publishes it, last month\'s databases are used', function () {
    $target = freshGeoipDirectory();
    $now = now('UTC')->format('Y-m');
    $last = now('UTC')->startOfMonth()->subMonth()->format('Y-m');

    Http::fake([
        "download.db-ip.com/free/dbip-city-lite-{$now}.mmdb.gz" => Http::response('', 404),
        "download.db-ip.com/free/dbip-asn-lite-{$now}.mmdb.gz" => Http::response('', 404),
        "download.db-ip.com/free/dbip-city-lite-{$last}.mmdb.gz" => Http::response(dbipDownload('GeoLite2-City')),
        "download.db-ip.com/free/dbip-asn-lite-{$last}.mmdb.gz" => Http::response(dbipDownload('GeoLite2-ASN')),
    ]);

    $this->artisan('security:geoip-update')->assertSuccessful();

    expect(app(IpLocation::class)->lookup('81.2.69.142')['city'])->toBe('London');

    removeGeoipDirectory($target);
});

test('a damaged or fake download is thrown away and the working database is kept', function () {
    $target = freshGeoipDirectory();
    mkdir($target, 0755, true);
    copy(base_path('tests/Fixtures/geoip/GeoLite2-City.mmdb'), "{$target}/dbip-city-lite.mmdb");
    $before = md5_file("{$target}/dbip-city-lite.mmdb");

    Http::fake(['download.db-ip.com/*' => Http::response(gzencode('<?php echo "not a database";'))]);

    $this->artisan('security:geoip-update')
        ->expectsOutputToContain('not a location database')
        ->assertFailed();

    expect(md5_file("{$target}/dbip-city-lite.mmdb"))->toBe($before)
        ->and(glob("{$target}/*.new"))->toBe([])
        ->and(glob("{$target}/*.gz"))->toBe([]);

    removeGeoipDirectory($target);
});

test('as part of a build it runs only for production installs, and never fails the build', function () {
    $target = freshGeoipDirectory();
    Http::fake(['download.db-ip.com/*' => Http::response('', 500)]);

    // A developer's or CI's composer install (dev packages): nothing fetched.
    putenv('COMPOSER_DEV_MODE=1');
    $this->artisan('security:geoip-update --build')->assertSuccessful();
    Http::assertNothingSent();

    // A production install (--no-dev): fetched, and a failure does not stop the build.
    putenv('COMPOSER_DEV_MODE=0');
    $this->artisan('security:geoip-update --build')->assertSuccessful();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'download.db-ip.com'));

    // Run by hand, the same failure is reported as one.
    $this->artisan('security:geoip-update')->assertFailed();

    putenv('COMPOSER_DEV_MODE');
    removeGeoipDirectory($target);
});

test('production builds fetch the databases by themselves, with no build command to add', function () {
    $scripts = json_decode(file_get_contents(base_path('composer.json')), true)['scripts'];

    expect($scripts['post-install-cmd'])->toContain('@php artisan security:geoip-update --build --ansi');
});
