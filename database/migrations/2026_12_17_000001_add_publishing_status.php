<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $t) {
            $t->string('status', 12)->default('published')->index();   // draft | published | archived
            $t->timestamp('publish_at')->nullable();                    // a future time = scheduled
        });
        Schema::table('posts', function (Blueprint $t) {
            $t->string('status', 12)->default('published')->index();
        });
        DB::table('pages')->where('is_published', false)->update(['status' => 'draft']);
        DB::table('posts')->whereNull('published_at')->update(['status' => 'draft']);
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $t) => $t->dropColumn(['status', 'publish_at']));
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('status'));
    }
};
