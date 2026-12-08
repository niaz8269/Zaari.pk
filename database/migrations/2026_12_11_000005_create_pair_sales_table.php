<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 5: one row per sale of a pair, frozen at the moment the order is delivered.
 * cost_basis is a SNAPSHOT: later changes to the pair's ledger never rewrite it. A returned pair keeps its (reversed) sale row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pair_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pair_id')->constrained()->restrictOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $t->unsignedInteger('gross_price');                  // what the customer paid for the pair (whole PKR)
            $t->decimal('discount_share', 14, 2)->default(0);    // this pair's share of the order's coupon discount
            $t->decimal('net_revenue', 14, 2);                   // gross_price - discount_share (shipping and COD fees are not revenue)
            $t->decimal('cost_basis', 14, 2);                    // FROZEN: acquisition + processing at the time of sale
            $t->decimal('packaging_cost', 14, 2)->default(0);    // selling expenses, tracked separately from the cost basis
            $t->decimal('payment_fee', 14, 2)->default(0);
            $t->decimal('other_expense', 14, 2)->default(0);
            $t->decimal('gross_profit', 14, 2);                  // net_revenue - cost_basis
            $t->decimal('contribution_profit', 14, 2);           // gross_profit - packaging - payment fee - other expense
            $t->timestamp('sold_at');
            $t->timestamp('reversed_at')->nullable();            // set when the order is returned
            $t->string('reversed_reason', 255)->nullable();
            $t->timestamps();
            $t->unique(['pair_id', 'order_item_id']);
            $t->index(['sold_at']);
            $t->index(['reversed_at']);
            $t->index('order_id');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE pair_sales ADD CONSTRAINT pair_sales_expenses_nonneg CHECK (packaging_cost >= 0 AND payment_fee >= 0 AND other_expense >= 0 AND cost_basis >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pair_sales');
    }
};
