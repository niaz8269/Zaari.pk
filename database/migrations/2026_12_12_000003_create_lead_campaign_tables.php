<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('name', 140);
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->string('template', 80)->nullable();            // approved WhatsApp template used (automated mode)
            $t->string('mode', 12)->default('manual');         // manual|api
            $t->string('status', 16)->default('draft')->index(); // draft|sending|ready|completed|cancelled
            $t->unsignedInteger('audience_total')->default(0); // everyone who matched
            $t->unsignedInteger('audience_reached')->default(0); // consented, so the only ones messages exist for
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('launched_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('lead_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_campaign_id')->constrained('lead_campaigns')->cascadeOnDelete();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 12)->default('whatsapp');
            $t->string('provider', 16)->nullable();
            // queued -> sent -> delivered -> read | failed | skipped (never sent: consent gone, etc.) | manual_pending -> manual_sent
            $t->string('status', 16)->default('queued')->index();
            $t->string('skip_reason', 120)->nullable();
            $t->text('body')->nullable();
            $t->string('provider_message_id', 120)->nullable()->index();
            $t->text('error')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete(); // staff who sent it by hand
            $t->timestamps();
            $t->unique(['lead_campaign_id', 'lead_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_messages');
        Schema::dropIfExists('lead_campaigns');
    }
};
