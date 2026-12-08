<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_segments', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120)->unique();
            $t->json('filters');                       // saved filter definition; members are always computed live
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('lead_segments'); }
};
