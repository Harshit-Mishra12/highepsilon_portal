<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Payments\Payments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Local-only demo data for the payment simulator: lists an approved Lawyer publicly (if they are not already) and opens one
 * bookable slot. The profile text is labelled synthetic. Real publication still goes through consent and Admin review.
 */
class DemoConsultation extends Command
{
    protected $signature = 'platform:demo-consultation {email : An approved Lawyer} {--fee=500 : Fee in INR} {--days=2}';

    protected $description = 'Open a bookable demo slot for an approved Lawyer (local/testing only, simulated payments)';

    public function handle(): int
    {
        if (! Payments::simulated() || ! app()->environment(['local', 'testing'])) {
            $this->error('Refused: needs PAYMENTS_DRIVER=simulated in a local or testing environment.');

            return self::FAILURE;
        }
        $user = DB::table('users')->where(['email' => $this->argument('email'), 'account_type' => 'lawyer'])->first();
        if (! $user || ! DB::table('lawyer_applications')->where(['user_id' => $user->id, 'status' => 'approved'])->exists()) {
            $this->error('No approved Lawyer with that email.');

            return self::FAILURE;
        }
        $fee = (int) round(((float) $this->option('fee')) * 100);
        if (! DB::table('lawyer_profiles')->where('user_id', $user->id)->whereNotNull('published')->exists()) {
            $profile = ['display_name' => $user->name.' (synthetic demo profile)', 'city' => 'Lucknow', 'district' => 'Lucknow', 'languages' => ['Hindi', 'English'], 'legal_areas' => ['Civil'],
                'courts' => ['District'], 'qualifications' => 'Synthetic demo data', 'experience_years' => 5, 'consultation_modes' => ['online'], 'consultation_fee_minor' => $fee,
                'practice_summary' => 'Synthetic profile created for the local payment simulator.', 'public_phone' => null, 'office_address' => null];
            DB::table('lawyer_profiles')->updateOrInsert(['user_id' => $user->id], ['draft' => json_encode($profile), 'published' => json_encode($profile), 'visible' => true, 'status' => 'published',
                'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $start = now()->addDays((int) $this->option('days'))->startOfHour()->addHour();
        $id = DB::table('availability_slots')->insertGetId(['user_id' => $user->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addHour(), 'mode' => 'online', 'fee_minor' => $fee, 'status' => 'open',
            'created_at' => now(), 'updated_at' => now()]);
        $this->info("Slot #$id opened for $start UTC at INR ".number_format($fee / 100, 2).'.');

        return self::SUCCESS;
    }
}
