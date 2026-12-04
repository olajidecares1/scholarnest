<?php

/*
| Suspicious-activity monitoring and blocking. See
| App\Services\Security\SecurityMonitor.
|
| Limits are deliberately generous for anything a real person might do:
| several pupils of one school can share one internet address (a mobile
| network, the school's Wi-Fi), and a careless limit would lock a whole
| school out. What no real person ever does (hacking tools, scanner
| addresses, break-in code in a link) is blocked at once.
*/

return [

    // Off switch for blocking (events are still recorded). For an emergency:
    // set SECURITY_BLOCKING=false in Laravel Cloud and redeploy.
    'blocking' => env('SECURITY_BLOCKING', true),

    // Addresses never blocked, comma separated: the office's fixed address.
    'allowlist' => array_filter(array_map('trim', explode(',', (string) env('SECURITY_ALLOWLIST', '')))),

    'limits' => [
        // Failed sign-ins from one address, in any portal.
        'login_per_ip' => ['attempts' => 20, 'minutes' => 15, 'block_minutes' => 24 * 60],

        // Failed sign-ins on one account, from anywhere: the account is
        // locked for a while, nobody's address is blocked.
        'login_per_account' => ['attempts' => 10, 'minutes' => 15, 'lock_minutes' => 15],

        // Wrong result PINs from one address.
        'result_pin' => ['attempts' => 40, 'minutes' => 15, 'block_minutes' => 60],

        // Break-in code in a link: three and the address is blocked.
        'injection' => ['attempts' => 3, 'minutes' => 10, 'block_minutes' => 24 * 60],

        // Pages that do not exist, from someone not signed in: a scanner.
        'not_found' => ['attempts' => 60, 'minutes' => 5, 'block_minutes' => 60],

        // Requests from one address with no session at all, per minute.
        'flood' => ['attempts' => 600, 'minutes' => 1, 'block_minutes' => 10],
    ],

    // Scanners and hacking tools: blocked the first time.
    'tool_block_minutes' => 24 * 60,

    // A block that comes back is longer each time, up to this.
    'max_block_days' => 30,

    // Where the GeoLite2 databases are (SecurityGeoipUpdateCommand puts them
    // there): empty for storage/app/geoip.
    'geoip_path' => env('SECURITY_GEOIP_PATH'),

    // How long events are kept.
    'keep_days' => 90,
];
