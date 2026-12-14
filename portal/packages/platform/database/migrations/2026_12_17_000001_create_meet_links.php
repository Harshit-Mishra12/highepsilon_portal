<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meet_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lawyer_id')->constrained('users');
            $table->foreignId('client_id')->constrained('users');
            // Retired rows stay, so their URL can never be handed to anyone else.
            $table->string('url', 191)->unique();
            $table->string('space_name', 191)->nullable();
            $table->string('provider', 20);
            $table->boolean('current')->nullable(); // true for the link in use, null once replaced
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();
            $table->unique(['lawyer_id', 'client_id', 'current']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meet_links');
    }
};
