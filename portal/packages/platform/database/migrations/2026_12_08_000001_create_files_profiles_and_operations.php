<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PL-02: private files. Scope personal = owner only; practice/case = practice permissions decide access.
        Schema::create('stored_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('practice_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('legal_case_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('scope');
            $table->string('source')->default('upload');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('scan_status')->default('pending_scan');
            $table->json('tags')->nullable();
            $table->uuid('upload_key')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['owner_id', 'upload_key']);
            $table->index(['practice_id', 'legal_case_id', 'deleted_at']);
        });
        Schema::create('file_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stored_file_id')->constrained()->restrictOnDelete();
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->string('direction'); // to_client | from_client
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('practice_client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('legal_case_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['recipient_user_id', 'revoked_at']);
            $table->index(['practice_client_id', 'revoked_at']);
        });

        // LW-01: editable profile draft separated from the reviewed published snapshot.
        Schema::create('lawyer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->json('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->string('status')->default('draft'); // draft | pending_review | changes_requested | published
            $table->json('published')->nullable();
            $table->unsignedInteger('published_revision')->nullable();
            $table->boolean('visible')->default(true);
            $table->timestamp('consented_at')->nullable();
            $table->string('city')->nullable()->index();
            $table->string('district')->nullable()->index();
            $table->text('review_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('profile_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lawyer_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('decision');
            $table->text('reason');
            $table->json('snapshot');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('mode');
            $table->unsignedBigInteger('fee_minor');
            $table->char('currency', 3)->default('INR');
            $table->string('status')->default('open');
            $table->timestamps();
            $table->index(['user_id', 'status', 'starts_at']);
        });

        // LW-03/PL-05: reminders with supersession so a rescheduled event never sends a stale notice.
        Schema::table('calendar_events', fn (Blueprint $table) => $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete());
        Schema::create('scheduled_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_event_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('event_revision');
            $table->dateTime('remind_at');
            $table->string('status')->default('pending'); // pending | sent | superseded
            $table->timestamps();
            $table->unique(['calendar_event_id', 'user_id', 'event_revision', 'remind_at'], 'reminder_unique');
            $table->index(['status', 'remind_at']);
        });

        // SA-05: owner-configured help/policy/official links. Empty until an administrator configures them.
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // SA-05: granular administrative staff capabilities. Existing administrators keep full authority.
        Schema::table('users', function (Blueprint $table) {
            $table->string('admin_role')->nullable();
            $table->json('admin_capabilities')->nullable();
            $table->string('pending_email')->nullable();
        });
        DB::table('users')->where('account_type', 'admin')->update(['admin_role' => 'super_admin']);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['admin_role', 'admin_capabilities', 'pending_email']));
        foreach (['platform_settings', 'scheduled_reminders'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('calendar_events', fn (Blueprint $table) => $table->dropConstrainedForeignId('cancelled_by'));
        foreach (['availability_slots', 'profile_reviews', 'lawyer_profiles', 'file_shares', 'stored_files'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
