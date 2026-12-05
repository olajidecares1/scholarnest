<?php

use App\Enums\UserRole;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

/**
 * Suspicious activity: recorded for the Super Admin's Security page, and the
 * address behind it blocked (App\Services\Security\SecurityMonitor, the
 * Firewall middleware, the sign-in listeners).
 *
 * Addresses here are from the documentation ranges, so they count as public;
 * 127.0.0.1, every other test's address, is never blocked.
 */
const ATTACKER = '198.51.100.7';
const SCHOOL_WIFI = '198.51.100.20';

beforeEach(function () {
    Cache::flush();
    $this->superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin, 'admin_role_id' => null, 'name' => 'Ada Owner']);
});

function from(string $ip)
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip]);
}

test('a scanner address is refused and the address blocked from the whole website', function () {
    from(ATTACKER)->get('/.env')->assertForbidden();

    expect(SecurityEvent::where('type', 'attack.scan')->sole()->ip_address)->toBe(ATTACKER)
        ->and(BlockedIp::where('ip_address', ATTACKER)->exists())->toBeTrue();

    // Everything else is refused now too, with a page saying why.
    from(ATTACKER)->get('/')->assertForbidden()->assertSee('Your internet address has been blocked');

    // Somebody else is not.
    from(SCHOOL_WIFI)->get('/')->assertOk();
});

test('a hacking tool is blocked the first time', function () {
    from(ATTACKER)->withHeader('User-Agent', 'sqlmap/1.7.2#stable (https://sqlmap.org)')->get('/')->assertForbidden();

    expect(SecurityEvent::where('type', 'attack.tool')->exists())->toBeTrue()
        ->and(BlockedIp::where('ip_address', ATTACKER)->exists())->toBeTrue();
});

test('break-in code in a link is refused, and three times blocks the address', function () {
    foreach (["/?id=1' OR '1'='1", '/?q=<script>alert(1)</script>', '/?file=../../../../etc/passwd'] as $i => $link) {
        from(ATTACKER)->get($link)->assertForbidden();
        expect(BlockedIp::where('ip_address', ATTACKER)->exists())->toBe($i === 2);
    }

    expect(SecurityEvent::where('type', 'attack.injection')->count())->toBe(3);
});

test('ordinary words in a link are not mistaken for break-in code', function () {
    from(SCHOOL_WIFI)->get('/?search=union+of+select+students&q=Mr+%26+Mrs+O%27Brien')->assertOk();

    expect(SecurityEvent::count())->toBe(0);
});

test('a private or shared address is recorded but never blocked, so a proxy\'s address cannot close the site', function () {
    from('10.0.4.12')->get('/.env')->assertForbidden();
    from('127.0.0.1')->get('/wp-login.php')->assertForbidden();

    expect(SecurityEvent::where('type', 'attack.scan')->count())->toBe(2)
        ->and(BlockedIp::count())->toBe(0);

    from('10.0.4.12')->get('/')->assertOk();
});

test('an address on the allowlist, or with blocking switched off, is never blocked', function () {
    config(['security.allowlist' => [ATTACKER]]);
    from(ATTACKER)->get('/.env')->assertForbidden();
    expect(BlockedIp::count())->toBe(0);

    config(['security.allowlist' => [], 'security.blocking' => false]);
    from(ATTACKER)->get('/.git/config')->assertForbidden();
    expect(BlockedIp::count())->toBe(0)
        ->and(SecurityEvent::where('type', 'attack.scan')->count())->toBe(2);
});

test('password guessing across many accounts from one address blocks it', function () {
    foreach (range(1, 20) as $i) {
        from(ATTACKER)->post(route('login'), ['login' => "victim{$i}@example.test", 'password' => 'Password123!']);
    }

    expect(SecurityEvent::where('type', 'login.failed')->count())->toBe(20)
        ->and(SecurityEvent::where('type', 'login.guessing')->exists())->toBeTrue()
        ->and(BlockedIp::where('ip_address', ATTACKER)->exists())->toBeTrue();

    // The password is never written down.
    expect(SecurityEvent::where('summary', 'like', '%Password123%')->exists())->toBeFalse();
});

test('an account guessed at from many addresses is locked for a while, then opens again', function () {
    $victim = User::factory()->create(['role' => UserRole::SchoolAdmin, 'email' => 'bursar@school.test']);

    foreach (range(1, 10) as $i) {
        from("198.51.100.{$i}")->post(route('login'), ['login' => 'bursar@school.test', 'password' => 'wrong']);
    }

    expect(SecurityEvent::where('type', 'account.locked')->exists())->toBeTrue()
        ->and(BlockedIp::count())->toBe(0);

    // Even the right password is refused while it is locked.
    from('198.51.100.99')->post(route('login'), ['login' => 'bursar@school.test', 'password' => 'password'])
        ->assertSessionHasErrors(['login' => 'This account is locked for 15 more minute(s) after too many failed sign-ins. Try again later, or reset your password.']);
    $this->assertGuest();

    $this->travel(16)->minutes();
    from('198.51.100.99')->post(route('login'), ['login' => 'bursar@school.test', 'password' => 'password']);
    $this->assertAuthenticatedAs($victim);
});

test('a Super Admin signing in from a new device is flagged once, and the team emailed', function () {
    Notification::fake();
    $agent = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    from(SCHOOL_WIFI)->withHeader('User-Agent', $agent)->post(route('login'), ['login' => $this->superAdmin->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($this->superAdmin);
    auth()->logout();

    from(SCHOOL_WIFI)->withHeader('User-Agent', $agent)->post(route('login'), ['login' => $this->superAdmin->email, 'password' => 'password']);

    $flagged = SecurityEvent::where('type', 'superadmin.new_device')->sole();
    expect($flagged->summary)->toContain('Ada Owner')
        ->and($flagged->details['browser'])->toBe('Safari on iPhone');

    Notification::assertSentTo($this->superAdmin, SecurityAlertNotification::class);
});

test('changes to roles and the team are copied to the Security page', function () {
    $this->actingAs($this->superAdmin);
    AuditLog::record('role.created', 'Created role "Support".');
    AuditLog::record('cms.page.updated', 'Updated the About page.');

    expect(SecurityEvent::where('type', 'sensitive.change')->pluck('summary')->all())->toBe(['Created role "Support".']);
});

test('the team is emailed at most once per kind of serious event every half hour', function () {
    Notification::fake();

    from('198.51.100.30')->get('/.env');
    from('198.51.100.31')->get('/.env');

    Notification::assertSentToTimes($this->superAdmin, SecurityAlertNotification::class, 2); // one scan, one block
    $this->travel(31)->minutes();
    from('198.51.100.32')->get('/.env');
    Notification::assertSentToTimes($this->superAdmin, SecurityAlertNotification::class, 4);
});

test('someone not signed in working through missing pages is blocked; signed-in people never are', function () {
    config(['security.limits.not_found' => ['attempts' => 5, 'minutes' => 5, 'block_minutes' => 60]]);

    foreach (range(1, 5) as $i) {
        from(ATTACKER)->get("/no-such-page-{$i}");
    }
    expect(BlockedIp::where('ip_address', ATTACKER)->exists())->toBeTrue();

    // The icons every phone asks for are not counted.
    foreach (range(1, 8) as $ignored) {
        from(SCHOOL_WIFI)->get('/apple-touch-icon.png');
    }
    expect(BlockedIp::where('ip_address', SCHOOL_WIFI)->exists())->toBeFalse();
});

test('a flood from one address with no session is blocked', function () {
    config(['security.limits.flood' => ['attempts' => 5, 'minutes' => 1, 'block_minutes' => 10]]);

    foreach (range(1, 6) as $ignored) {
        from(ATTACKER)->get('/');
    }

    expect(SecurityEvent::where('type', 'flood')->exists())->toBeTrue()
        ->and(BlockedIp::where('ip_address', ATTACKER)->exists())->toBeTrue();
});

test('a block that comes back is longer each time', function () {
    from(ATTACKER)->get('/.env');
    expect(BlockedIp::sole()->blocked_until->diffInHours(now(), true))->toBeGreaterThan(23.0)->toBeLessThan(25.0);

    $this->travel(25)->hours();
    from(ATTACKER)->get('/.git/config');
    expect(BlockedIp::sole()->times_blocked)->toBe(2)
        ->and(BlockedIp::sole()->blocked_until->diffInHours(now(), true))->toBeGreaterThan(47.0);
});

test('the Security page lists events and blocks, and says what address the website sees', function () {
    from(ATTACKER)->get('/.env');

    from(SCHOOL_WIFI)->actingAs($this->superAdmin)->get(route('super-admin.security.index'))
        ->assertOk()
        ->assertSee('Scanner')
        ->assertSee(ATTACKER)
        ->assertSee('Your address, as the website sees it')
        ->assertSee(SCHOOL_WIFI)
        ->assertSee('Unblock');
});

test('a Super Admin can block and unblock an address, but not their own or a private one', function () {
    from(SCHOOL_WIFI)->actingAs($this->superAdmin)->from(route('super-admin.security.index'))
        ->post(route('super-admin.security.block'), ['ip_address' => ATTACKER, 'duration' => 'forever', 'reason' => 'Spam'])
        ->assertSessionHas('status');

    $block = BlockedIp::sole();
    expect($block->blocked_until)->toBeNull()->and($block->blocked_by)->toBe($this->superAdmin->id);
    from(ATTACKER)->get('/')->assertForbidden();

    from(SCHOOL_WIFI)->actingAs($this->superAdmin)->delete(route('super-admin.security.unblock', $block))->assertSessionHas('status');
    expect(from(ATTACKER)->get('/')->getStatusCode())->not->toBe(403);

    from(SCHOOL_WIFI)->actingAs($this->superAdmin)->from(route('super-admin.security.index'))
        ->post(route('super-admin.security.block'), ['ip_address' => SCHOOL_WIFI, 'duration' => '60'])
        ->assertSessionHasErrors('ip_address');
    from(SCHOOL_WIFI)->actingAs($this->superAdmin)->from(route('super-admin.security.index'))
        ->post(route('super-admin.security.block'), ['ip_address' => '192.168.1.5', 'duration' => '60'])
        ->assertSessionHasErrors('ip_address');

    expect(BlockedIp::count())->toBe(0);
});

test('only team members given the Security permission see the page', function () {
    $role = AdminRole::create(['name' => 'Support', 'slug' => 'support', 'permissions' => ['manage_support_tickets']]);
    $member = User::factory()->create(['role' => UserRole::SuperAdmin, 'admin_role_id' => $role->id]);

    $this->actingAs($member)->get(route('super-admin.security.index'))->assertForbidden();

    $role->update(['permissions' => ['manage_security']]);
    $this->actingAs($member->fresh())->get(route('super-admin.security.index'))->assertOk();
});

test('an address can be unblocked from the console, for the day the Super Admin is the one locked out', function () {
    from(ATTACKER)->get('/.env');

    $this->artisan('security:unblock', ['ip' => ATTACKER])->assertSuccessful();
    expect(BlockedIp::count())->toBe(0);
    from(ATTACKER)->get('/')->assertOk();
});

test('old events are cleared after 90 days', function () {
    from(ATTACKER)->get('/.env');
    $this->travel(91)->days();

    $this->artisan('security:prune')->assertSuccessful();
    expect(SecurityEvent::count())->toBe(0);
});

test('behind Cloudflare every limit counts the visitor\'s own address, not Cloudflare\'s', function () {
    Route::middleware('web')->get('/__visitor-address', fn (Request $request) => $request->ip().'|'.($request->secure() ? 'https' : 'http'));

    // Through Cloudflare and the load balancer: the visitor's address, and https still counts.
    $this->withServerVariables([
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 102.89.34.10, 172.70.100.20',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_CF_CONNECTING_IP' => '102.89.34.10',
    ])->get('https://localhost/__visitor-address')->assertOk()->assertSeeText('102.89.34.10|https');

    // Not from Cloudflare: a CF-Connecting-IP header the visitor made up is ignored.
    $this->withServerVariables([
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTP_X_FORWARDED_FOR' => '41.58.9.9',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_CF_CONNECTING_IP' => '8.8.8.8',
    ])->get('https://localhost/__visitor-address')->assertOk()->assertSeeText('41.58.9.9|https');
});
