<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            // How a conversion was attributed: 'account' (the order belongs to the linked account) or 'phone' (guest order with the same WhatsApp number).
            // Null when the lead was marked converted by hand, or has not converted.
            $t->string('conversion_basis', 8)->nullable()->after('first_order_id');
            $t->index('first_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropIndex(['first_order_id']);
            $t->dropColumn('conversion_basis');
        });
    }
};
