<?php

namespace App\Console\Commands;

use App\Models\CbtTestAttempt;
use Illuminate\Console\Command;

/**
 * Hand in the CBT attempts whose time ran out with the page closed.
 *
 * With the page open the timer hands the test in itself. A student who shut
 * the browser or lost power would otherwise leave their attempt open until
 * they came back, and their score off the report card until then. Two
 * minutes' grace, so a page that is about to hand in on its own does.
 */
class CloseExpiredCbtAttemptsCommand extends Command
{
    protected $signature = 'cbt:close-expired';

    protected $description = 'Submit CBT attempts whose time ran out with the page closed, and put their scores on the report card';

    public function handle(): int
    {
        $closed = 0;

        CbtTestAttempt::query()
            ->whereNull('submitted_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now()->subMinutes(2))
            ->whereHas('test')
            ->with('test')
            ->chunkById(100, function ($attempts) use (&$closed) {
                foreach ($attempts as $attempt) {
                    $attempt->close(autoSubmitted: true);
                    $closed++;
                }
            });

        $this->info("Closed {$closed} expired CBT attempt(s).");

        return self::SUCCESS;
    }
}
