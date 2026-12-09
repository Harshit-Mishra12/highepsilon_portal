<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type')->default('client')->index();
            $table->string('mobile', 30)->nullable();
            $table->string('account_status')->default('unverified')->index();
            $table->string('public_id')->nullable()->unique();
        });
        Schema::create('lawyer_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->string('status')->default('submitted')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->string('bar_council');
            $table->string('enrolment_number');
            $table->string('practice_name');
            $table->string('city');
            $table->text('review_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('application_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lawyer_application_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('decision');
            $table->text('reason');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('practices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role');
            $table->string('status')->default('active');
            $table->unique(['practice_id', 'user_id']);
            $table->timestamps();
        });
        Schema::create('practice_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('lawyer_seats');
            $table->string('verified_payment_reference')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action')->index();
            $table->string('subject_type');
            $table->string('subject_id');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'practice_entitlements', 'memberships', 'practices', 'application_reviews', 'lawyer_applications'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['account_type', 'mobile', 'account_status', 'public_id']));
    }
};
