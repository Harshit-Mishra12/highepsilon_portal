<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * SA-03 entitlement history, SA-05 append-only audit log (+ role/practice context), operations heartbeats,
 * dictation capability reports and SA-02 versioned per-page rate configuration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_entitlement_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_id')->constrained()->restrictOnDelete();
            $table->string('action', 30); // assigned | renewed | upgraded | downgraded
            $table->unsignedInteger('lawyer_seats');
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->string('source', 30);
            $table->string('payment_reference')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['practice_id', 'id']);
        });

        Schema::table('audit_events', function (Blueprint $table) {
            $table->string('actor_role', 40)->nullable();
            $table->unsignedBigInteger('practice_id')->nullable()->index();
            $table->index(['subject_type', 'subject_id']);
        });
        $this->protectAuditLog();

        Schema::create('operations_heartbeats', function (Blueprint $table) {
            $table->string('name', 60)->primary();
            $table->string('status', 20);
            $table->string('detail')->nullable();
            $table->timestamp('recorded_at');
        });

        Schema::create('dictation_reports', function (Blueprint $table) {
            $table->id();
            $table->string('outcome', 30);
            $table->string('language', 10);
            $table->string('mode', 12);
            $table->string('browser', 40)->nullable();
            $table->string('platform', 20)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['outcome', 'language']);
        });

        Schema::create('category_rates', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30); // application | profile_pdf | land_record
            $table->unsignedInteger('rate_minor'); // per canonical page, in paise
            $table->decimal('tax_percent', 5, 2)->nullable(); // null until the owner approves the tax rule
            $table->date('effective_from');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['category', 'effective_from']);
        });
    }

    /** MySQL triggers refuse any change to a recorded audit event. Where the database user may not create triggers this is reported on the health page. */
    private function protectAuditLog(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        try {
            DB::unprepared("CREATE TRIGGER audit_events_no_update BEFORE UPDATE ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'");
            DB::unprepared("CREATE TRIGGER audit_events_no_delete BEFORE DELETE ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'");
        } catch (Throwable $e) {
            Log::warning('Audit log triggers could not be created: '.$e->getMessage());
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_delete');
        }
        Schema::dropIfExists('category_rates');
        Schema::dropIfExists('dictation_reports');
        Schema::dropIfExists('operations_heartbeats');
        Schema::table('audit_events', function (Blueprint $table) {
            $table->dropIndex(['subject_type', 'subject_id']);
            $table->dropColumn(['actor_role', 'practice_id']);
        });
        Schema::dropIfExists('practice_entitlement_history');
    }
};
