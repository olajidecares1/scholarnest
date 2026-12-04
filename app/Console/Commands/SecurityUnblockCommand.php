<?php

namespace App\Console\Commands;

use App\Models\BlockedIp;
use App\Services\Security\SecurityMonitor;
use Illuminate\Console\Command;

/**
 * For the day the Super Admin's own address is blocked and the Security page
 * cannot be reached: run from the Laravel Cloud console.
 *
 *   php artisan security:unblock 102.89.1.2
 *   php artisan security:unblock --all
 */
class SecurityUnblockCommand extends Command
{
    protected $signature = 'security:unblock {ip? : The address to unblock} {--all : Unblock every address}';

    protected $description = 'Unblock an address (or all of them) blocked by the security monitor';

    public function handle(SecurityMonitor $monitor): int
    {
        if ($this->option('all')) {
            $ips = BlockedIp::pluck('ip_address');
            $ips->each(fn (string $ip) => $monitor->unblock($ip));
            $this->info("Unblocked {$ips->count()} address(es).");

            return self::SUCCESS;
        }

        $ip = (string) $this->argument('ip');

        if ($ip === '' || ! BlockedIp::where('ip_address', $ip)->exists()) {
            $this->error($ip === '' ? 'Give an address, or --all.' : "{$ip} is not blocked.");

            return self::FAILURE;
        }

        $monitor->unblock($ip);
        $this->info("Unblocked {$ip}.");

        return self::SUCCESS;
    }
}
