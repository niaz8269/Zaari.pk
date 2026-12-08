<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Stage 2: one row per physical pair, plus its status history. Cost ledger, allocation and sales tables come in later stages. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pairs', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 80)->unique();
            $t->foreignId('purchase_id')->constrained()->restrictOnDelete(); // a lot with pairs cannot be deleted
            $t->foreignId('bale_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('brand', 120)->nullable();                // may stay empty: unidentified brand
            $t->string('model', 160)->nullable();                // may stay empty: unidentified model
            $t->string('shoe_type', 40)->nullable();            // sneaker, loafer, boot...
            $t->string('size', 12)->nullable();
            $t->string('size_system', 6)->default('EU');
            $t->string('colour', 60)->nullable();
            $t->string('grade', 1)->nullable();                  // A | B | C | D
            $t->text('defects')->nullable();
            $t->text('inspection_notes')->nullable();
            $t->decimal('estimated_value', 14, 2)->nullable();   // expected resale value, used by weighted allocation
            $t->unsignedInteger('selling_price')->nullable();    // whole PKR, like the storefront
            $t->string('status', 24)->default('received')->index();
            // cached totals of the cost ledger (the ledger itself arrives in the cost-allocation stage)
            $t->decimal('allocated_cost', 14, 2)->default(0);
            $t->decimal('processing_cost', 14, 2)->default(0);
            $t->decimal('cost_basis', 14, 2)->default(0);
            $t->timestamp('cost_locked_at')->nullable();
            // storefront link, filled when the pair is published
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('reserved_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $t->timestamp('reserved_until')->nullable();
            $t->timestamp('listed_at')->nullable();
            $t->timestamp('sold_at')->nullable();
            $t->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('inspected_at')->nullable();
            $t->timestamps();
            $t->index(['purchase_id', 'status']);
            $t->index(['bale_id', 'status']);
            $t->index('grade');
            $t->index('brand');
            $t->index('size');
        });

        Schema::create('pair_status_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pair_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 24)->nullable();
            $t->string('to_status', 24);
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['pair_id', 'created_at']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE pairs ADD CONSTRAINT pairs_amounts_nonneg CHECK (allocated_cost >= 0 AND processing_cost >= 0 AND cost_basis >= 0 AND (estimated_value IS NULL OR estimated_value >= 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pair_status_histories');
        Schema::dropIfExists('pairs');
    }
};
