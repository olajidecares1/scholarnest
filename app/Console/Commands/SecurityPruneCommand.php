<?php

namespace App\Console\Commands;

use App\Models\BlockedIp;
use App\Models\SecurityEvent;
use Illuminate\Console\Command;

/**
 * Daily: security events older than config('security.keep_days'), and blocks
 * that ended over a month ago (kept that long so a returning address is
 * blocked for longer, see SecurityMonitor::block()).
 */
class SecurityPruneCommand extends Command
{
    protected $signature = 'security:prune';

    protected $description = 'Delete old security events and long-expired address blocks';

    public function handle(): int
    {
        $events = SecurityEvent::where('created_at', '<', now()->subDays((int) config('security.keep_days', 90)))->delete();
        $blocks = BlockedIp::whereNotNull('blocked_until')->where('blocked_until', '<', now()->subDays(30))->delete();

        $this->info("Deleted {$events} event(s) and {$blocks} expired block(s).");

        return self::SUCCESS;
    }
}
