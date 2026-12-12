<?php

namespace HighEpsilon\Platform\Console;

use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Payments\Settlement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Local-only cast for exercising every scenario: six approved, publicly listed Lawyers (own practices, simulated plans, open slots),
 * six verified Clients and bookings in different states. Everything is synthetic, uses @demo.highepsilon.test addresses and goes
 * through the same payment code as real use. Safe to run again: existing demo accounts are kept. Login details are written to the
 * ignored storage/local-setup/LOCAL-ACCESS.txt, never printed.
 */
class DemoData extends Command
{
    protected $signature = 'platform:demo-data';

    protected $description = 'Create synthetic demo Lawyers, Clients, slots and bookings (local/testing, payment simulator on)';

    private const LAWYERS = [
        ['Adv. Anita Verma', 'Lucknow', ['Hindi', 'English'], ['Family', 'Civil'], ['District', 'High Court'], 800, 12],
        ['Adv. Rohit Sharma', 'Kanpur', ['Hindi'], ['Criminal'], ['District', 'Sessions'], 600, 8],
        ['Adv. Meera Iyer', 'Lucknow', ['English', 'Hindi'], ['Property', 'Civil'], ['High Court'], 1500, 18],
        ['Adv. Imran Khan', 'Varanasi', ['Hindi', 'Urdu'], ['Property', 'Consumer'], ['District', 'Consumer Forum'], 500, 6],
        ['Adv. Pooja Singh', 'Agra', ['Hindi', 'English'], ['Labour', 'Civil'], ['District', 'Labour Court'], 700, 10],
        ['Adv. Sanjay Gupta', 'Prayagraj', ['Hindi', 'English'], ['Tax', 'Corporate'], ['High Court', 'Tribunal'], 2000, 22],
    ];

    private const CLIENTS = ['Rajesh Kumar', 'Sunita Devi', 'Amit Tiwari', 'Neha Agarwal', 'Vikram Yadav', 'Farah Siddiqui'];

    public function handle(): int
    {
        if (! Payments::simulated() || ! app()->environment(['local', 'testing'])) {
            $this->error('Refused: needs PAYMENTS_DRIVER=simulated in a local or testing environment.');

            return self::FAILURE;
        }
        $this->callSilent('platform:sample-plans');
        $password = Str::password(14, symbols: false);
        $made = [];
        $lawyers = [];
        foreach (self::LAWYERS as $i => [$name, $city, $languages, $areas, $courts, $fee, $years]) {
            $n = $i + 1;
            $email = "demo.lawyer$n@demo.highepsilon.test";
            $user = DB::table('users')->where('email', $email)->first() ?? $this->user($name, $email, 'lawyer', $password, $made);
            $lawyers[] = $user;
            if (DB::table('lawyer_applications')->where('user_id', $user->id)->exists()) {
                continue;
            }
            DB::table('lawyer_applications')->insert(['user_id' => $user->id, 'reference' => (string) Str::uuid(), 'status' => 'approved', 'revision' => 1, 'bar_council' => 'SYNTHETIC DEMO — NOT REAL CREDENTIALS',
                'enrolment_number' => 'DEMO-'.$n, 'practice_name' => $name.' Chambers (demo)', 'city' => $city, 'created_at' => now(), 'updated_at' => now()]);
            $profile = ['display_name' => $name.' (demo)', 'city' => $city, 'district' => $city, 'languages' => $languages, 'legal_areas' => $areas, 'courts' => $courts, 'qualifications' => 'LLB (synthetic demo data)',
                'experience_years' => $years, 'consultation_modes' => $i % 2 ? ['online', 'phone'] : ['online', 'in_person'], 'consultation_fee_minor' => $fee * 100,
                'practice_summary' => 'Synthetic demo profile for testing. Not a real lawyer.', 'public_phone' => null, 'office_address' => null];
            DB::table('lawyer_profiles')->insert(['user_id' => $user->id, 'draft' => json_encode($profile), 'published' => json_encode($profile), 'published_revision' => 1, 'visible' => true, 'status' => 'published',
                'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $practice = DB::table('practices')->insertGetId(['name' => $name.' Chambers (demo)', 'owner_id' => $user->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('memberships')->insert(['practice_id' => $practice, 'user_id' => $user->id, 'role' => 'firm_administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('practice_entitlements')->insert(['practice_id' => $practice, 'lawyer_seats' => 3, 'verified_payment_reference' => 'SIM-SEED-'.$n, 'source' => 'simulated',
                'starts_at' => now(), 'expires_at' => now()->addMonths(2), 'created_at' => now(), 'updated_at' => now()]);
            foreach ([1, 2, 3, 5] as $d => $day) {
                $start = now()->addDays($day)->setTime(10 + ($i + $d) % 6, 0);
                DB::table('availability_slots')->insert(['user_id' => $user->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(45), 'mode' => $d % 2 ? 'phone' : 'online',
                    'fee_minor' => $fee * 100, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $clients = [];
        foreach (self::CLIENTS as $i => $name) {
            $email = 'demo.client'.($i + 1).'@demo.highepsilon.test';
            $clients[] = DB::table('users')->where('email', $email)->first() ?? $this->user($name, $email, 'client', $password, $made);
        }
        if (! DB::table('bookings')->whereIn('client_id', collect($clients)->pluck('id'))->exists()) {
            $this->scenarios($lawyers, $clients);
        }
        if ($made) {
            $this->recordAccess($made, $password);
        }
        $this->info(count($made).' demo account(s) created; the rest already existed. Login details: storage/local-setup/LOCAL-ACCESS.txt (not printed).');

        return self::SUCCESS;
    }

    private function user(string $name, string $email, string $type, string $password, array &$made): object
    {
        $id = DB::table('users')->insertGetId(['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'account_type' => $type, 'account_status' => 'active', 'email_verified_at' => now(),
            'public_id' => ($type === 'lawyer' ? 'LAW-' : 'CLI-').Str::ulid(), 'created_at' => now(), 'updated_at' => now()]);
        $made[] = [$type, $email];

        return DB::table('users')->find($id);
    }

    /** Practice records and bookings in different states, created through the real payment path. */
    private function scenarios(array $lawyers, array $clients): void
    {
        $practiceOf = fn ($lawyer) => DB::table('memberships')->where(['user_id' => $lawyer->id, 'role' => 'firm_administrator'])->value('practice_id');
        // Clients 1-3 are records of lawyer 1's practice (client 1 and 2 linked to their portal accounts) with a case and a shared update.
        $practice = $practiceOf($lawyers[0]);
        foreach ([0, 1, 2] as $i) {
            $record = DB::table('practice_clients')->insertGetId(['practice_id' => $practice, 'name' => $clients[$i]->name, 'email' => $clients[$i]->email, 'portal_user_id' => $i < 2 ? $clients[$i]->id : null,
                'linked_at' => $i < 2 ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
            $case = DB::table('legal_cases')->insertGetId(['practice_id' => $practice, 'practice_client_id' => $record, 'reference' => 'DEMO-'.(100 + $i), 'title' => ['Property boundary dispute', 'Maintenance petition', 'Cheque dishonour notice'][$i],
                'case_type' => ['Civil', 'Family', 'Criminal'][$i], 'court' => 'District Court (demo)', 'parties' => $clients[$i]->name.' v. Demo Respondent', 'status' => 'active',
                'private_notes' => 'Synthetic internal note.', 'next_date' => now()->addDays(10 + $i)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('case_assignments')->insert(['legal_case_id' => $case, 'user_id' => $lawyers[0]->id, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            if ($i < 2) {
                DB::table('case_updates')->insert(['legal_case_id' => $case, 'author_id' => $lawyers[0]->id, 'recipient_id' => $clients[$i]->id, 'title' => 'Hearing date fixed',
                    'body' => 'Synthetic update: the next hearing date has been fixed. Please keep your documents ready.', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $slotOf = fn ($lawyer, $n = 0) => DB::table('availability_slots')->where(['user_id' => $lawyer->id, 'status' => 'open'])->orderBy('starts_at')->skip($n)->first();
        $pay = function (object $client, object $slot) {
            $booking = Settlement::reserve($slot->id, $client);
            $order = DB::table('payment_orders')->where('id', DB::table('bookings')->where('id', $booking)->value('payment_order_id'))->first();
            [$payload, $signature] = Payments::simulatedEvent($order, 'success');
            Payments::handleEvent($payload, $signature);

            return $booking;
        };
        // Client 4: confirmed upcoming booking. Client 5: finished and released (earnings available). Client 6: finished, disputed (Admin decision needed).
        $pay($clients[3], $slotOf($lawyers[1]));
        $done = $pay($clients[4], $slotOf($lawyers[2]));
        $dispute = $pay($clients[5], $slotOf($lawyers[2]));
        DB::table('bookings')->whereIn('id', [$done, $dispute])->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2)]);
        Settlement::respond($done, $clients[4], 'completed');
        Settlement::respond($done, $lawyers[2], 'completed');
        Settlement::respond($dispute, $clients[5], 'dispute');
        Settlement::respond($dispute, $lawyers[2], 'completed');
        // A pending checkout that has not been paid yet (client 1 with lawyer 4) shows the reservation hold.
        Settlement::reserve($slotOf($lawyers[3])->id, $clients[0]);
    }

    private function recordAccess(array $made, string $password): void
    {
        $path = base_path('../storage/local-setup/LOCAL-ACCESS.txt');
        // Only a real local run writes the access file; automated tests must never touch it.
        if (! app()->environment('local') || ! is_dir(dirname($path))) {
            return;
        }
        $lines = ["\nSynthetic demo cast (".now()->toDateString().') — one shared password for all of them, local development only', 'Password: '.$password];
        foreach ($made as [$type, $email]) {
            $lines[] = ucfirst($type).': '.$email;
        }
        file_put_contents($path, implode("\n", $lines)."\n", FILE_APPEND);
    }
}
