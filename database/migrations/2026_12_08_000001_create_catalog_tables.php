<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('phone', 20)->nullable()->after('email');
            $t->string('role', 20)->default('customer')->index()->after('password'); // customer|staff|manager|admin
            $t->boolean('is_active')->default(true)->after('role');
            $t->boolean('marketing_consent')->default(false);
            $t->text('admin_notes')->nullable();
            $t->string('segment', 30)->nullable()->index();
        });

        Schema::create('size_guides', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('unit_note')->nullable();
            $t->json('columns');          // e.g. ["EU","UK","US","PK","Foot length (cm)"]
            $t->json('rows');             // array of arrays matching columns
            $t->text('fit_tips')->nullable();
            $t->text('measure_help')->nullable();
            $t->timestamps();
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->foreignId('size_guide_id')->nullable()->constrained('size_guides')->nullOnDelete();
            $t->json('option_type_ids')->nullable(); // which options products in this category use
            $t->string('meta_title')->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('collections', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->boolean('is_featured')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('position')->default(0);
            $t->string('meta_title')->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->timestamps();
        });

        // Flexible option system: Size, Color, Fabric, Fit, ...
        Schema::create('option_types', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('display', 12)->default('button'); // button|swatch|select
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('option_values', function (Blueprint $t) {
            $t->id();
            $t->foreignId('option_type_id')->constrained()->cascadeOnDelete();
            $t->string('value');
            $t->string('slug');
            $t->string('hex', 9)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['option_type_id', 'slug']);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('size_guide_id')->nullable()->constrained('size_guides')->nullOnDelete();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('sku', 60)->unique();
            $t->string('brand')->nullable();
            $t->string('gender', 12)->nullable()->index(); // men|women|unisex|kids
            $t->text('short_description')->nullable();
            $t->longText('description')->nullable();
            $t->unsignedInteger('price');                  // PKR, whole rupees
            $t->unsignedInteger('sale_price')->nullable();
            $t->timestamp('sale_starts_at')->nullable();
            $t->timestamp('sale_ends_at')->nullable();
            $t->string('status', 12)->default('draft')->index(); // draft|active|archived
            $t->boolean('is_featured')->default(false)->index();
            $t->boolean('is_best_seller')->default(false)->index();
            $t->boolean('is_trending')->default(false);
            $t->timestamp('published_at')->nullable();
            $t->json('badges')->nullable();
            $t->json('specs')->nullable();                 // category-specific attributes (material, fabric, fit...)
            $t->string('fit_note')->nullable();
            $t->string('video_url')->nullable();
            $t->string('meta_title')->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->unsignedInteger('sold_count')->default(0)->index();
            $t->unsignedInteger('view_count')->default(0);
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->timestamps();
            $t->softDeletes();
            $t->index('name');
        });

        Schema::create('collection_product', function (Blueprint $t) {
            $t->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position')->default(0);
            $t->primary(['collection_id', 'product_id']);
        });

        Schema::create('category_product', function (Blueprint $t) { // extra categories
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->primary(['category_id', 'product_id']);
        });

        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('sku', 80)->unique();
            $t->string('barcode', 60)->nullable();
            $t->unsignedInteger('price')->nullable();      // override
            $t->unsignedInteger('sale_price')->nullable(); // override
            $t->integer('stock')->default(0);
            $t->unsignedInteger('low_stock_threshold')->default(3);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['product_id', 'is_active']);
        });

        Schema::create('option_value_product_variant', function (Blueprint $t) {
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('option_value_id')->constrained()->cascadeOnDelete();
            $t->primary(['product_variant_id', 'option_value_id'], 'ovpv_primary');
            $t->index('option_value_id');
        });

        Schema::create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('color_value_id')->nullable()->constrained('option_values')->nullOnDelete();
            $t->string('path');
            $t->string('alt')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('inventory_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->integer('change');
            $t->integer('stock_after');
            $t->string('type', 24)->index(); // initial|adjustment|sale|cancel_restore|return_restock|import|manual
            $t->string('reference')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['product_variant_id', 'created_at']);
        });

        Schema::create('stock_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $t->string('email')->nullable();
            $t->string('phone', 20)->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->timestamps();
            $t->unique(['product_variant_id', 'email']);
        });
    }

    public function down(): void
    {
        foreach (['stock_notifications','inventory_movements','product_images','option_value_product_variant','product_variants','category_product','collection_product','products','option_values','option_types','collections','categories','size_guides'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['phone','role','is_active','marketing_consent','admin_notes','segment']));
    }
};
