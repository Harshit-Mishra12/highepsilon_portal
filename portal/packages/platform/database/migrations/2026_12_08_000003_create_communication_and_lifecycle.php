<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PL-06: persistent conversations limited to linked practice relationships and firm groups.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // practice_client | firm_group
            $table->foreignId('practice_id')->constrained()->restrictOnDelete();
            $table->foreignId('practice_client_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['type', 'practice_client_id']);
        });
        Schema::create('conversation_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->timestamps();
            $table->unique(['conversation_id', 'user_id']);
        });
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_message_id');
            $table->text('body')->nullable();
            $table->foreignId('stored_file_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['sender_id', 'client_message_id']);
            $table->index(['conversation_id', 'id']);
        });

        // SA-05: requester-only support history with assigned staff.
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->string('category');
            $table->string('subject');
            $table->string('status')->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['status', 'assigned_to']);
        });
        Schema::create('support_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });

        // PL-01: verified account deletion requests (mobile settings and a public web route).
        Schema::create('deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('channel');
            $table->string('status')->default('requested'); // requested | verified | completed | rejected
            $table->text('reason')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['status']);
        });
    }

    public function down(): void
    {
        foreach (['deletion_requests', 'support_replies', 'support_tickets', 'messages', 'conversation_members', 'conversations'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
