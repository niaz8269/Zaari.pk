<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where did this line start? 'showroom' when it was added from the virtual store; null for ordinary shopping.
        Schema::table('cart_items', fn (Blueprint $t) => $t->string('source', 16)->nullable()->after('quantity'));
        Schema::table('order_items', fn (Blueprint $t) => $t->string('source', 16)->nullable());
        Schema::table('orders', function (Blueprint $t) { $t->string('source', 16)->nullable()->index(); });

        // Anonymous, first-party showroom analytics: no names, emails, phones or IP addresses.
        Schema::create('showroom_events', function (Blueprint $t) {
            $t->id();
            $t->string('visit', 36)->index();            // random id kept in the browser tab, not tied to any account
            $t->string('event', 24)->index();
            $t->unsignedBigInteger('product_id')->nullable()->index();
            $t->string('section', 40)->nullable();
            $t->string('tier', 12)->nullable();
            $t->string('device', 8)->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showroom_events');
        Schema::table('orders', function (Blueprint $t) { $t->dropIndex(['source']); $t->dropColumn('source'); });
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('source'));
        Schema::table('cart_items', fn (Blueprint $t) => $t->dropColumn('source'));
    }
};
