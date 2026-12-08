<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showroom_sections', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('title', 80);
            $t->string('tagline', 120)->nullable();
            $t->string('accent', 9)->default('#C9A24A');
            $t->string('link', 255)->nullable();                       // the department's ordinary page on this site
            $t->string('kind', 8)->default('rules');                   // rules | manual | mixed
            $t->json('rule')->nullable();                              // {type: newest|premium|brand|keywords|sale, ...}
            $t->unsignedTinyInteger('slot_limit')->default(13);
            $t->unsignedInteger('position')->default(0)->index();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('showroom_section_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('showroom_section_id')->constrained('showroom_sections')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position')->default(0);
            $t->unique(['showroom_section_id', 'product_id']);
        });

        Schema::create('showroom_models', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('path');                                        // random name on the public disk, never the uploaded name
            $t->string('original_name', 160)->nullable();
            $t->unsignedInteger('size_bytes');
            $t->unsignedInteger('triangles')->default(0);
            $t->string('checksum', 64);
            $t->json('hotspots')->nullable();                          // [{label, x, y, z}]
            $t->boolean('is_active')->default(true);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Start from the departments the showroom already uses, so nothing changes until an administrator edits them.
        foreach (config('showroom.departments', []) as $i => $d) {
            DB::table('showroom_sections')->insert([
                'key' => $d['key'], 'title' => $d['title'], 'tagline' => $d['tagline'] ?? null, 'accent' => $d['accent'] ?? '#C9A24A', 'link' => $d['link'] ?? null,
                'kind' => 'rules', 'rule' => json_encode($d['rule'] ?? []), 'slot_limit' => 13, 'position' => $i + 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('showroom_models');
        Schema::dropIfExists('showroom_section_products');
        Schema::dropIfExists('showroom_sections');
    }
};
