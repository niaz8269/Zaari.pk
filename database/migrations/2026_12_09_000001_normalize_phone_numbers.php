<?php

use App\Http\Controllers\CheckoutController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Earlier builds stored phone numbers with spaces/plus signs (the normaliser had a bug). Clean them once. */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([['orders', 'phone'], ['orders', 'ship_phone'], ['users', 'phone'], ['addresses', 'phone']] as [$table, $col]) {
            DB::table($table)->whereNotNull($col)->orderBy('id')->select('id', $col)->chunkById(200, function ($rows) use ($table, $col) {
                foreach ($rows as $r) {
                    $n = CheckoutController::normalizePhone($r->$col);
                    if ($n !== null && $n !== $r->$col) DB::table($table)->where('id', $r->id)->update([$col => $n]);
                }
            });
        }
    }

    public function down(): void
    {
        // data clean-up only; nothing to undo
    }
};
