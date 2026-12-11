<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PAY-21: administrators can hold a lawyer's payouts and must say why; manual payout reconciliation records who decided and why. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('reason', 300);
            $table->foreignId('held_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::table('payouts', function (Blueprint $table) {
            $table->string('resolution_note', 300)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn('resolution_note');
        });
        Schema::dropIfExists('payout_holds');
    }
};
