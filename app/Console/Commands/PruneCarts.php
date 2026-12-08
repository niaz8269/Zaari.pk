<?php

namespace App\Console\Commands;

use App\Models\Cart;
use Illuminate\Console\Command;

class PruneCarts extends Command
{
    protected $signature = 'zaari:prune-carts {--days=30 : Delete guest carts idle for this many days}';

    protected $description = 'Delete abandoned guest carts (signed-in customers keep theirs). Cart items go with them.';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $n = Cart::whereNull('user_id')->where(fn ($q) => $q->where('last_activity_at', '<', $cutoff)->orWhere(fn ($q) => $q->whereNull('last_activity_at')->where('created_at', '<', $cutoff)))->delete();
        $this->info("Deleted {$n} abandoned guest cart(s).");

        return self::SUCCESS;
    }
}
