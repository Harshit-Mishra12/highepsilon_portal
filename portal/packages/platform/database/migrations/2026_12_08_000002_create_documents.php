<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SA-02: reviewed catalogue. Published revisions are immutable; samples are synthetic and never legally reviewed.
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('category'); // application | lawsuit | deed
            $table->string('department')->nullable();
            $table->string('court')->nullable();
            $table->string('application_type')->nullable();
            $table->string('state');
            $table->string('district')->nullable();
            $table->string('audience'); // lawyer | client | both
            $table->string('deed_type')->nullable();
            $table->boolean('is_sample')->default(false);
            $table->string('status')->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['category', 'status', 'state']);
        });
        Schema::create('template_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_template_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->longText('body');
            $table->json('fields');
            $table->json('attachments');
            $table->text('usage_guidance')->nullable();
            $table->json('sample_values')->nullable();
            $table->string('status')->default('draft'); // draft | published | retired
            $table->string('reviewer_name')->nullable();
            $table->date('review_date')->nullable();
            $table->text('review_evidence')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['document_template_id', 'revision']);
        });

        // PL-03/LW-04/LW-05: drafts with immutable revisions; private notes are stored apart from printable text.
        Schema::create('drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('practice_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('legal_case_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('template_revision_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind');
            $table->string('title');
            $table->unsignedInteger('current_revision')->default(1);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->index(['practice_id', 'legal_case_id']);
        });
        Schema::create('draft_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('title');
            $table->longText('body');
            $table->json('values');
            $table->json('attachment_refs');
            $table->text('private_notes')->nullable();
            $table->unsignedInteger('base_revision')->nullable();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->uuid('change_key')->nullable();
            $table->char('content_digest', 64);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['draft_id', 'revision']);
            $table->unique(['draft_id', 'change_key']);
        });
        Schema::create('signature_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('original_path');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('source');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('signature_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_revision_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('signature_image_id')->constrained()->restrictOnDelete();
            $table->char('content_digest', 64);
            $table->json('placements');
            $table->text('consent_text');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('consented_at')->useCurrent();
        });
        Schema::create('draft_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_revision_id')->constrained()->restrictOnDelete();
            $table->string('kind'); // preview | final
            $table->string('status');
            $table->string('path')->nullable();
            $table->unsignedInteger('page_count')->nullable();
            $table->char('content_digest', 64);
            $table->foreignId('signature_application_id')->nullable()->constrained()->restrictOnDelete();
            $table->char('artifact_sha256', 64)->nullable();
            $table->string('render_profile');
            $table->text('error')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['draft_revision_id', 'kind']);
        });
        Schema::create('draft_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_revision_id')->constrained()->restrictOnDelete();
            $table->string('kind'); // lawyer_review | client_confirmation
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('content_digest', 64);
            $table->text('note')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['draft_revision_id', 'kind', 'user_id']);
        });
        Schema::create('confirmation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draft_revision_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('status')->default('pending');
            $table->text('response_note')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['client_user_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['confirmation_requests', 'draft_confirmations', 'draft_outputs', 'signature_applications', 'signature_images', 'draft_revisions', 'drafts', 'template_revisions', 'document_templates'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
