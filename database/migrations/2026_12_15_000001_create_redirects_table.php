<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redirects', function (Blueprint $t) {
            $t->id();
            $t->string('from_path', 400)->unique();          // lower-case, starts with "/", no query string
            $t->string('to_url', 600);                       // an internal path ("/shop") or a full https:// address
            $t->unsignedSmallInteger('status_code')->default(301);
            $t->boolean('is_active')->default(true);
            $t->string('source', 12)->default('manual');     // manual | auto (created when a slug changed)
            $t->string('note', 200)->nullable();
            $t->unsignedInteger('hits')->default(0);
            $t->timestamp('last_hit_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('redirects'); }
};
