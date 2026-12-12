<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PL-06: a confirmed booking also permits private chat, between that Client and lawyer, with no practice involved.
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('practice_id')->nullable()->change();
            $table->foreignId('client_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('lawyer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['type', 'client_id', 'lawyer_id']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['type', 'client_id', 'lawyer_id']);
            $table->dropConstrainedForeignId('client_id');
            $table->dropConstrainedForeignId('lawyer_id');
        });
    }
};
