<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('practices', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_demo')->default(false);
        });
        Schema::table('memberships', fn (Blueprint $table) => $table->json('permissions')->nullable());
        Schema::table('practice_entitlements', fn (Blueprint $table) => $table->string('source')->default('provider'));
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('term');
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3)->default('INR');
            $table->unsignedInteger('lawyer_seats');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('team_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_id')->constrained()->restrictOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('email');
            $table->string('role');
            $table->string('status')->default('pending');
            $table->boolean('reserves_seat');
            $table->json('permissions')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['practice_id', 'status', 'expires_at']);
        });
        Schema::create('practice_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('mobile', 30)->nullable();
            $table->foreignId('pending_portal_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('portal_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();
            $table->index(['practice_id', 'name']);
        });
        Schema::create('legal_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_id')->constrained()->restrictOnDelete();
            $table->foreignId('practice_client_id')->constrained()->restrictOnDelete();
            $table->string('reference');
            $table->string('title');
            $table->string('case_type');
            $table->string('court');
            $table->text('parties');
            $table->string('status')->default('active');
            $table->date('next_date')->nullable();
            $table->text('private_notes')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['practice_id', 'reference']);
            $table->index(['practice_id', 'status', 'next_date']);
        });
        Schema::create('case_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['legal_case_id', 'user_id']);
        });
        Schema::create('case_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('body');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('case_fee_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('kind');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->string('source')->default('manual');
            $table->string('reference');
            $table->text('description');
            $table->date('entry_date');
            $table->timestamps();
        });
        Schema::create('practice_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('priority');
            $table->string('status')->default('pending');
            $table->dateTime('deadline');
            $table->timestamps();
            $table->index(['assigned_to', 'status', 'deadline']);
        });
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_case_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('type');
            $table->string('title');
            $table->dateTime('starts_at');
            $table->string('venue')->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->string('source')->default('practice-entered');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
        Schema::create('platform_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('event_key')->unique();
            $table->string('title');
            $table->string('url')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['platform_notices', 'calendar_events', 'practice_tasks', 'case_fee_entries', 'case_updates', 'case_assignments', 'legal_cases', 'practice_clients', 'team_invitations', 'subscription_plans'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('practice_entitlements', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn('permissions'));
        Schema::table('practices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn('is_demo');
        });
    }
};
