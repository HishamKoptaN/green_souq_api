<?php

namespace App\Console\Commands;

use App\Features\Users\Data\Models\User;
use Illuminate\Console\Command;

class PruneGuestAccounts extends Command
{
    protected $signature = 'guests:prune {days=30}';

    protected $description = 'Delete inactive anonymous guest accounts';

    public function handle(): int
    {
        $days = (int) $this->argument('days');

        $count = User::query()
            ->where('is_guest', true)
            ->where('updated_at', '<=', now()->subDays($days))
            ->delete();

        $this->info("Pruned {$count} guest accounts.");

        return self::SUCCESS;
    }
}
