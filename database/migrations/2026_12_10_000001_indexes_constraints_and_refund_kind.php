<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only. Composite indexes for queries the storefront and admin really run, database-level guards against
 * impossible values, and a `kind` on payments so a refund can be stored as its own row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->index(['user_id', 'placed_at'], 'orders_user_placed_idx');   // customer order history
            $t->index(['status', 'placed_at'], 'orders_status_placed_idx'); // admin lists and reports
            $t->index('email', 'orders_email_idx');                          // guest lookups and admin search
        });
        Schema::table('products', fn (Blueprint $t) => $t->index(['status', 'published_at'], 'products_status_published_idx'));
        Schema::table('reviews', fn (Blueprint $t) => $t->index(['product_id', 'status'], 'reviews_product_status_idx'));
        Schema::table('product_variants', fn (Blueprint $t) => $t->index(['is_active', 'stock'], 'variants_active_stock_idx'));
        Schema::table('coupon_redemptions', function (Blueprint $t) {
            $t->index(['coupon_id', 'user_id'], 'redemptions_coupon_user_idx');
            $t->index(['coupon_id', 'phone'], 'redemptions_coupon_phone_idx');
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->string('kind', 12)->default('payment')->after('order_id'); // payment | refund
            $t->index(['order_id', 'kind'], 'payments_order_kind_idx');
        });

        // CHECK constraints: MySQL 8.0.16+/MariaDB 10.2+. SQLite (used by the tests) cannot add them with ALTER, so skip there.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE product_variants ADD CONSTRAINT product_variants_stock_nonneg CHECK (stock >= 0)');
            DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_positive CHECK (quantity >= 1)');
            DB::statement('ALTER TABLE cart_items ADD CONSTRAINT cart_items_quantity_positive CHECK (quantity >= 1)');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE product_variants DROP CONSTRAINT product_variants_stock_nonneg');
            DB::statement('ALTER TABLE order_items DROP CONSTRAINT order_items_quantity_positive');
            DB::statement('ALTER TABLE cart_items DROP CONSTRAINT cart_items_quantity_positive');
        }
        Schema::table('payments', function (Blueprint $t) { $t->dropIndex('payments_order_kind_idx'); $t->dropColumn('kind'); });
        Schema::table('coupon_redemptions', function (Blueprint $t) { $t->dropIndex('redemptions_coupon_user_idx'); $t->dropIndex('redemptions_coupon_phone_idx'); });
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropIndex('variants_active_stock_idx'));
        Schema::table('reviews', fn (Blueprint $t) => $t->dropIndex('reviews_product_status_idx'));
        Schema::table('products', fn (Blueprint $t) => $t->dropIndex('products_status_published_idx'));
        Schema::table('orders', function (Blueprint $t) { $t->dropIndex('orders_user_placed_idx'); $t->dropIndex('orders_status_placed_idx'); $t->dropIndex('orders_email_idx'); });
    }
};
