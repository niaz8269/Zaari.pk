<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('description')->nullable();
            $t->string('type', 16); // percent|fixed|free_shipping
            $t->unsignedInteger('value')->default(0);
            $t->unsignedInteger('min_subtotal')->default(0);
            $t->unsignedInteger('max_discount')->nullable();
            $t->unsignedInteger('usage_limit')->nullable();
            $t->unsignedInteger('per_user_limit')->nullable();
            $t->unsignedInteger('used_count')->default(0);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('carts', function (Blueprint $t) {
            $t->id();
            $t->string('token', 64)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('coupon_code', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 20)->nullable();
            $t->timestamp('recovery_sent_at')->nullable();
            $t->timestamp('last_activity_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('quantity')->default(1);
            $t->timestamps();
            $t->unique(['cart_id', 'product_variant_id']);
        });

        Schema::create('wishlists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'product_id']);
        });

        Schema::create('addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('label', 40)->nullable();
            $t->string('name');
            $t->string('phone', 20);
            $t->string('province', 40);
            $t->string('city', 80);
            $t->string('address', 500);
            $t->string('postal_code', 10)->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('shipping_rates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('province', 40)->nullable();   // null = any
            $t->string('city', 80)->nullable();       // null = any
            $t->unsignedInteger('rate')->default(0);
            $t->unsignedInteger('free_over')->nullable();
            $t->unsignedSmallInteger('eta_min')->default(2);
            $t->unsignedSmallInteger('eta_max')->default(5);
            $t->unsignedInteger('priority')->default(0); // higher = more specific
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 24)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('email')->nullable();
            $t->string('phone', 20);
            $t->string('customer_name');
            $t->string('ship_name');
            $t->string('ship_phone', 20);
            $t->string('ship_province', 40);
            $t->string('ship_city', 80);
            $t->string('ship_address', 500);
            $t->string('ship_postal_code', 10)->nullable();
            $t->unsignedInteger('subtotal');
            $t->unsignedInteger('discount')->default(0);
            $t->unsignedInteger('shipping')->default(0);
            $t->unsignedInteger('total');
            $t->string('coupon_code', 40)->nullable();
            $t->string('payment_method', 20);           // cod|bank_transfer|online
            $t->string('payment_status', 24)->default('pending'); // pending|awaiting_verification|paid|failed|refunded
            $t->string('status', 20)->default('pending')->index(); // pending|confirmed|processing|shipped|delivered|cancelled|returned
            $t->string('courier')->nullable();
            $t->string('tracking_number')->nullable();
            $t->text('customer_note')->nullable();
            $t->text('admin_note')->nullable();
            $t->boolean('stock_deducted')->default(false);
            $t->string('tracking_token', 40)->unique();
            $t->timestamp('placed_at')->nullable()->index();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->index('phone');
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('sku', 80);
            $t->string('size')->nullable();
            $t->string('color')->nullable();
            $t->json('options')->nullable();
            $t->string('image')->nullable();
            $t->unsignedInteger('unit_price');
            $t->unsignedInteger('original_price');
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('total');
            $t->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20);
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('method', 20);
            $t->unsignedInteger('amount');
            $t->string('status', 24)->default('pending'); // pending|awaiting_verification|paid|failed|refunded
            $t->string('reference')->nullable();
            $t->string('proof_path')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('verified_at')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('phone', 20)->nullable();
            $t->timestamps();
        });

        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('author_name');
            $t->unsignedTinyInteger('rating');
            $t->string('title')->nullable();
            $t->text('body')->nullable();
            $t->boolean('is_verified_purchase')->default(false);
            $t->string('status', 12)->default('pending')->index(); // pending|approved|rejected
            $t->timestamps();
        });

        Schema::create('return_requests', function (Blueprint $t) {
            $t->id();
            $t->string('number', 24)->unique();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 12);                       // return|exchange
            $t->string('status', 16)->default('requested')->index(); // requested|approved|rejected|received|completed
            $t->string('reason');
            $t->text('details')->nullable();
            $t->json('photos')->nullable();
            $t->text('admin_note')->nullable();
            $t->unsignedInteger('refund_amount')->nullable();
            $t->timestamps();
        });

        Schema::create('return_request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('return_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('quantity')->default(1);
            $t->foreignId('exchange_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->boolean('restock')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['return_request_items','return_requests','reviews','coupon_redemptions','payments','order_status_histories','order_items','orders','shipping_rates','addresses','wishlists','cart_items','carts','coupons'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
