<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-005: a team or multi-person conversation has its own meeting link, apart from any lawyer and client pair.
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('meet_url', 191)->nullable()->unique();
            $table->string('meet_space', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['meet_url']);
            $table->dropColumn(['meet_url', 'meet_space']);
        });
    }
};
