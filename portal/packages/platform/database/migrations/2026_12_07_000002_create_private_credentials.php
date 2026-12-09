<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credential_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lawyer_application_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('path')->unique();
            $table->string('original_name');
            $table->string('scan_status')->default('pending_scan');
            $table->timestamps();
        });
        Schema::create('application_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lawyer_application_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->json('details');
            $table->unique(['lawyer_application_id', 'revision']);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_versions');
        Schema::dropIfExists('credential_files');
    }
};
