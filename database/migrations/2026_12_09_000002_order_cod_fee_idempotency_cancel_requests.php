<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedInteger('cod_fee')->default(0)->after('shipping');          // COD handling fee, kept apart from shipping
            $t->string('idempotency_key', 64)->nullable()->unique()->after('tracking_token'); // one checkout form = one order
            $t->timestamp('cancel_requested_at')->nullable();                         // customer asked to cancel a confirmed order
            $t->string('cancel_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropUnique(['idempotency_key']);
            $t->dropColumn(['cod_fee', 'idempotency_key', 'cancel_requested_at', 'cancel_reason']);
        });
    }
};
