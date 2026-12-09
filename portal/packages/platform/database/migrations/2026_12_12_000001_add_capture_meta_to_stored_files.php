<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stored_files', function (Blueprint $table) {
            // Device-reported capture details (PL-07). Never proof of presence: the device clock and location can be altered.
            $table->json('capture_meta')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stored_files', fn (Blueprint $table) => $table->dropColumn('capture_meta'));
    }
};
