<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PL-05: an alert is deduplicated per person. A key unique across everyone silently dropped all recipients but the first.
        Schema::table('platform_notices', function (Blueprint $table) {
            $table->unique(['user_id', 'event_key']);
            $table->dropUnique(['event_key']);
        });
    }

    public function down(): void
    {
        Schema::table('platform_notices', function (Blueprint $table) {
            $table->unique('event_key');
            $table->dropUnique(['user_id', 'event_key']);
        });
    }
};
