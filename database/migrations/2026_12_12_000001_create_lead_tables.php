<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->string('lead_code', 16)->nullable()->unique();
            $t->string('name', 120);
            $t->string('phone_e164', 20)->unique();
            $t->string('country_code', 3)->nullable();
            $t->string('gender', 8)->nullable()->index();            // men|women|both
            $t->string('size_uk', 8)->nullable()->index();           // 3..13 or 'other'
            $t->string('budget_band', 16)->nullable()->index();
            $t->string('status', 20)->default('new')->index();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source', 40)->nullable()->index();
            $t->string('landing_page', 255)->nullable();
            $t->string('utm_source', 80)->nullable();
            $t->string('utm_medium', 80)->nullable();
            $t->string('utm_campaign', 120)->nullable()->index();
            $t->timestamp('first_seen_at')->nullable();
            $t->timestamp('last_submission_at')->nullable();
            $t->timestamp('last_contacted_at')->nullable();
            $t->timestamp('next_follow_up_at')->nullable()->index();
            $t->timestamp('converted_at')->nullable();
            $t->unsignedBigInteger('first_order_id')->nullable();
            $t->text('internal_notes')->nullable();
            // Consent: contacting about the enquiry is separate from promotional messages.
            $t->timestamp('contact_consent_at')->nullable();
            $t->boolean('marketing_consent')->default(false)->index();
            $t->timestamp('marketing_consent_at')->nullable();
            $t->string('consent_version', 24)->nullable();
            $t->timestamp('opted_out_at')->nullable();
            $t->string('opt_out_token', 40)->unique();
            $t->string('consent_ip_hash', 64)->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index('created_at');
        });

        Schema::create('lead_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('key', 24);
            $t->unique(['lead_id', 'key']);
            $t->index('key');
        });

        Schema::create('lead_brands', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('key', 32);
            $t->unique(['lead_id', 'key']);
            $t->index('key');
        });

        Schema::create('lead_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->json('payload');
            $t->string('page', 255)->nullable();
            $t->string('source', 40)->nullable();
            $t->string('utm_campaign', 120)->nullable();
            $t->boolean('marketing_consent')->default(false);
            $t->string('ip_hash', 64)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('lead_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // staff member, null = system/visitor
            $t->string('type', 32)->index();   // submitted|resubmitted|status|note|assigned|follow_up|contacted|edited|linked|converted|consent|opt_out
            $t->string('summary', 255);
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['lead_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['lead_activities', 'lead_submissions', 'lead_brands', 'lead_categories', 'leads'] as $t) Schema::dropIfExists($t);
    }
};
