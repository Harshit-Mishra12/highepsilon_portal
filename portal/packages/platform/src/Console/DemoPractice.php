<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Local-only stand-in for a paid plan, so practice work can be exercised before payments exist. The practice is marked
 * as a demo (shown as such in the UI, refused outside local/testing) and gets a "local_demo" entitlement with no
 * payment reference. It never creates accounts, approvals or practices: those go through the normal flows.
 */
class DemoPractice extends Command
{
    protected $signature = 'platform:demo-practice {email : An approved Lawyer who already created a practice} {--seats=3}';

    protected $description = 'Give an approved Lawyer\'s practice a LOCAL DEMO plan (local/testing only, no payment)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Refused: demo plans are only allowed in local or testing environments.');

            return self::FAILURE;
        }
        $user = DB::table('users')->where(['email' => $this->argument('email'), 'account_type' => 'lawyer'])->first();
        if (! $user || ! DB::table('lawyer_applications')->where(['user_id' => $user->id, 'status' => 'approved'])->exists()) {
            $this->error('No approved Lawyer with that email.');

            return self::FAILURE;
        }
        $practice = DB::table('practices')->where('owner_id', $user->id)->first();
        if (! $practice) {
            $this->error('Create the practice on the Website first.');

            return self::FAILURE;
        }
        if (DB::table('practice_entitlements')->where('practice_id', $practice->id)->exists()) {
            $this->line('Practice '.$practice->id.' already has a plan record; nothing changed.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($practice, $user) {
            DB::table('practices')->where('id', $practice->id)->update(['is_demo' => true, 'updated_at' => now()]);
            DB::table('practice_entitlements')->insert(['practice_id' => $practice->id, 'lawyer_seats' => max(1, (int) $this->option('seats')),
                'verified_payment_reference' => null, 'source' => 'local_demo', 'starts_at' => now(), 'expires_at' => now()->addMonth(),
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('practice_entitlement_history')->insert(['practice_id' => $practice->id, 'action' => 'assigned', 'lawyer_seats' => max(1, (int) $this->option('seats')), 'starts_at' => now(), 'expires_at' => now()->addMonth(),
                'source' => 'local_demo', 'payment_reference' => null, 'actor_id' => $user->id, 'reason' => 'Local demo plan; no payment', 'created_at' => now()]);
            Audit::record($user->id, 'practice.local_demo_plan', 'practice', $practice->id);
        });
        $this->info('Local demo plan added to practice '.$practice->id.' ('.$practice->name.').');

        return self::SUCCESS;
    }
}
