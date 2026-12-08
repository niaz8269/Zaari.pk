<?php

namespace App\Console\Commands;

use App\Services\PairSaleService;
use Illuminate\Console\Command;

class ReleaseReservations extends Command
{
    protected $signature = 'zaari:release-reservations';

    protected $description = 'Release manual pair reservations whose hold time has passed (stock goes back on sale).';

    public function handle(PairSaleService $sales): int
    {
        $this->info('Released '.$sales->expireReservations().' expired reservation(s).');

        return self::SUCCESS;
    }
}
