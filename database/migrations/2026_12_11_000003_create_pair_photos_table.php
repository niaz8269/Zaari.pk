<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Stage 3: the real photographs of each individual pair. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pair_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pair_id')->constrained()->cascadeOnDelete();
            $t->string('path');                              // public disk
            $t->string('caption', 160)->nullable();          // e.g. "left heel wear"
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('is_primary')->default(false);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['pair_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pair_photos');
    }
};
