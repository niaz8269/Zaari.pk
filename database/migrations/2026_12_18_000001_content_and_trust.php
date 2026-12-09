<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('slug', 100)->unique();
            $t->string('description', 400)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::table('posts', function (Blueprint $t) {
            $t->foreignId('post_category_id')->nullable()->constrained('post_categories')->nullOnDelete();
            $t->string('author_name', 80)->nullable();
            $t->json('related_skus')->nullable();     // products shown under the story ("Shop the story")
        });
        Schema::table('reviews', function (Blueprint $t) {
            $t->text('reply')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('review_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('review_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 24);                  // inappropriate | fake | off_topic | personal_info | other
            $t->string('note', 300)->nullable();
            $t->string('reporter_hash', 64);           // hash of IP + user agent, never the raw IP
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
            $t->unique(['review_id', 'reporter_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reports');
        Schema::table('reviews', fn (Blueprint $t) => $t->dropConstrainedForeignId('replied_by'));
        Schema::table('reviews', fn (Blueprint $t) => $t->dropColumn(['reply', 'replied_at']));
        Schema::table('posts', fn (Blueprint $t) => $t->dropConstrainedForeignId('post_category_id'));
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn(['author_name', 'related_skus']));
        Schema::dropIfExists('post_categories');
    }
};
