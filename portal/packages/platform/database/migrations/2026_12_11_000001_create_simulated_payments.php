<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TX-01..TX-03 payment records. The provider is abstracted: until the owner supplies approved ICICI access, only a clearly labelled
 * simulator (local/testing) can move an order to "paid", through the same verified-event path a real provider webhook would use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_orders', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30);
            $table->string('provider_ref', 80)->unique();
            $table->string('purpose', 20); // plan | booking
            $table->foreignId('payer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('practice_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('base_minor');
            $table->unsignedBigInteger('tax_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->string('status', 20)->default('created'); // created | paid | failed | expired | exception | refunded
            $table->string('note')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['purpose', 'status']);
            $table->index(['payer_id', 'id']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider_event_id', 80)->unique();
            $table->foreignId('payment_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 40);
            $table->string('result', 30); // applied | duplicate_order_state | rejected_amount | unknown_order
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('availability_slot_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('lawyer_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('mode', 30);
            $table->unsignedBigInteger('fee_minor');
            $table->unsignedBigInteger('tax_minor');
            $table->unsignedBigInteger('platform_fee_minor');
            $table->unsignedBigInteger('lawyer_net_minor');
            $table->text('terms');
            $table->string('status', 20)->default('pending_payment'); // pending_payment | confirmed | expired | payment_failed | cancelled | completed | needs_resolution | refunded
            $table->timestamp('reservation_expires_at');
            $table->foreignId('payment_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('client_response', 20)->nullable(); // completed | no_show | dispute
            $table->string('lawyer_response', 20)->nullable();
            $table->string('release_state', 20)->default('none'); // none | held | released | frozen | refunded
            $table->text('resolution_note')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'status']);
            $table->index(['lawyer_id', 'status']);
            $table->index(['status', 'reservation_expires_at']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('payout_id')->nullable();
            $table->string('bucket', 12); // held | available | reserved | paid_out
            $table->string('kind', 30);
            $table->bigInteger('amount_minor');
            $table->string('reference', 120)->unique(); // makes every posting idempotent
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'bucket']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('reason');
            $table->string('status', 20)->default('requested'); // requested | approved | processed | rejected
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('provider_ref', 80)->nullable();
            $table->timestamps();
            $table->unique('payment_order_id');
        });

        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('holder_name');
            $table->string('ifsc', 11);
            $table->text('account_encrypted');
            $table->string('account_masked', 20);
            $table->string('status', 20)->default('pending'); // pending | verified
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 20)->default('requested'); // requested | paid | failed | unknown
            $table->string('provider_ref', 80)->nullable();
            $table->string('idempotency_key', 80)->unique();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['payouts', 'beneficiaries', 'refunds', 'ledger_entries', 'bookings', 'payment_events', 'payment_orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
