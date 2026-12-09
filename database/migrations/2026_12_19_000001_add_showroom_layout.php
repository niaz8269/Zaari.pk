<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('showroom_sections', fn (Blueprint $t) => $t->string('layout', 12)->default('standard'));   // standard | gallery | shelves
    }

    public function down(): void
    {
        Schema::table('showroom_sections', fn (Blueprint $t) => $t->dropColumn('layout'));
    }
};
