<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 4: the cost ledger and allocation runs.
 * Ledger rows are never edited or deleted: a correction is a new row, a removal is a void with a reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allocation_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $t->string('method', 10);                                   // equal | weighted | manual
            $t->decimal('landed_cost', 14, 2);                          // the amount that was split (snapshot)
            $t->decimal('total_allocated', 14, 2);                      // always equals landed_cost
            $t->unsignedInteger('pairs_count');
            $t->boolean('excluded_unsellable')->default(false);         // unsellable pairs were deliberately left out
            $t->decimal('moved_writeoff', 14, 2)->default(0);           // cost moved onto sellable pairs because of that (0 = none)
            $t->string('note', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->timestamp('superseded_at')->nullable();                 // set when a later run replaces this one
            $t->foreignId('superseded_by')->nullable();                 // id of the replacing run
            $t->index(['purchase_id', 'created_at']);
        });

        Schema::create('pair_cost_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pair_id')->constrained()->restrictOnDelete(); // the ledger must outlive any attempt to delete a pair
            $t->string('kind', 12);                                     // acquisition | cleaning | repair | other
            $t->decimal('amount', 14, 2);                               // signed: a correction may be negative (needs a reason)
            $t->string('reason', 255)->nullable();
            $t->foreignId('allocation_run_id')->nullable()->constrained('allocation_runs')->restrictOnDelete();
            $t->boolean('post_sale')->default(false);                   // recorded after the pair's cost was locked by a sale
            $t->timestamp('voided_at')->nullable();
            $t->string('voided_reason', 255)->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['pair_id', 'voided_at']);
            $t->index(['allocation_run_id']);
            $t->index(['post_sale']);
        });

        Schema::table('purchases', function (Blueprint $t) {
            $t->foreignId('current_allocation_run_id')->nullable()->after('notes');
            $t->boolean('allocation_stale')->default(false)->after('current_allocation_run_id'); // landed cost changed after the last run
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE pair_cost_entries ADD CONSTRAINT pair_cost_entries_kind_ok CHECK (kind IN ('acquisition','cleaning','repair','other'))");
            DB::statement("ALTER TABLE allocation_runs ADD CONSTRAINT allocation_runs_method_ok CHECK (method IN ('equal','weighted','manual'))");
        }
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn(['current_allocation_run_id', 'allocation_stale']));
        Schema::dropIfExists('pair_cost_entries');
        Schema::dropIfExists('allocation_runs');
    }
};
