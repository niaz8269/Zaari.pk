<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Stage 1: suppliers, purchases (bulk lots), their documents and bales. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->string('contact_person', 120)->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('country', 80)->nullable();
            $t->string('city', 80)->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index('name');
        });

        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('lot_number', 40)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete(); // a supplier with purchases cannot be deleted
            $t->date('purchase_date');
            $t->string('status', 16)->default('ordered')->index(); // ordered | in_transit | received | closed | cancelled
            $t->string('currency', 3)->default('PKR');
            $t->decimal('exchange_rate', 14, 6)->default(1);          // PKR per 1 unit of the purchase currency
            $t->decimal('purchase_price', 14, 2)->default(0);         // in the purchase currency
            $t->decimal('purchase_price_pkr', 14, 2)->default(0);     // purchase_price x exchange_rate, rounded
            $t->decimal('transport_cost', 14, 2)->default(0);         // PKR
            $t->decimal('customs_cost', 14, 2)->default(0);           // PKR
            $t->decimal('other_cost', 14, 2)->default(0);             // PKR (a supplier credit can be entered as a negative amount)
            $t->decimal('landed_cost_pkr', 14, 2)->default(0);        // everything above, in PKR
            $t->decimal('amount_paid_pkr', 14, 2)->default(0);
            $t->string('payment_status', 10)->default('unpaid')->index(); // unpaid | partial | paid (derived from the amounts)
            $t->unsignedInteger('bales_expected')->default(0);
            $t->unsignedInteger('pairs_expected')->default(0);
            $t->date('received_at')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['supplier_id', 'purchase_date']);
            $t->index('purchase_date');
        });

        Schema::create('purchase_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20)->default('invoice'); // invoice | customs | payment_proof | packing_list | other
            $t->string('path');                         // private disk
            $t->string('original_name');
            $t->unsignedInteger('size')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['purchase_id', 'type']);
        });

        Schema::create('bales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $t->string('code', 50)->unique();
            $t->unsignedInteger('pairs_expected')->default(0);
            $t->unsignedInteger('pairs_received')->nullable();     // null until counted
            $t->string('status', 12)->default('expected')->index(); // expected | received | sorting | sorted
            $t->date('received_at')->nullable();
            $t->decimal('weight_kg', 8, 2)->nullable();
            $t->text('discrepancy_note')->nullable();
            $t->timestamps();
            $t->index('purchase_id');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_amounts_nonneg CHECK (purchase_price >= 0 AND exchange_rate > 0 AND transport_cost >= 0 AND customs_cost >= 0 AND amount_paid_pkr >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bales');
        Schema::dropIfExists('purchase_documents');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('suppliers');
    }
};
