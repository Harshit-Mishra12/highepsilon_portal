<?php

namespace HighEpsilon\Platform\Testing;

use HighEpsilon\Platform\Models\User;
use Illuminate\Support\Facades\DB;

trait FoundationFixtures
{
    private function account(string $type = 'lawyer', bool $verified = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['account_type' => $type, 'account_status' => $verified ? 'active' : 'unverified', 'email_verified_at' => $verified ? now() : null,
            'public_id' => $verified && $type !== 'admin' ? strtoupper(substr($type, 0, 3)).'-'.strtoupper(bin2hex(random_bytes(4))) : null,
            'admin_role' => $type === 'admin' ? 'super_admin' : null])->save();

        return $user;
    }

    private function application(User $user, string $status = 'submitted'): int
    {
        return DB::table('lawyer_applications')->insertGetId(['user_id' => $user->id, 'reference' => fake()->uuid(), 'status' => $status, 'revision' => 1,
            'bar_council' => 'Test council', 'enrolment_number' => 'TEST123', 'practice_name' => 'Test practice', 'city' => 'Lucknow', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function approvedLawyer(): User
    {
        $user = $this->account('lawyer');
        $this->application($user, 'approved');

        return $user;
    }

    /** Synthetic verified test entitlement; never a production billing record. */
    private function practiceFor(User $owner, int $seats = 3): int
    {
        $id = DB::table('practices')->insertGetId(['name' => 'Test practice '.$owner->id, 'owner_id' => $owner->id, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('memberships')->insert(['practice_id' => $id, 'user_id' => $owner->id, 'role' => 'firm_administrator', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('practice_entitlements')->insert(['practice_id' => $id, 'lawyer_seats' => $seats, 'verified_payment_reference' => 'TEST-VERIFIED-'.$id,
            'source' => 'provider', 'starts_at' => now()->subDay(), 'expires_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function member(int $practice, string $role, array $permissions = []): User
    {
        $user = in_array($role, ['clerk', 'accountant'], true) ? $this->account('staff') : $this->approvedLawyer();
        DB::table('memberships')->insert(['practice_id' => $practice, 'user_id' => $user->id, 'role' => $role, 'status' => 'active',
            'permissions' => json_encode($permissions), 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    private function clientRecord(int $practice, ?User $portal = null): int
    {
        return DB::table('practice_clients')->insertGetId(['practice_id' => $practice, 'name' => 'Client '.fake()->lastName(), 'email' => fake()->safeEmail(),
            'portal_user_id' => $portal?->id, 'linked_at' => $portal ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function caseFor(int $practice, int $client, array $assignees = []): int
    {
        $id = DB::table('legal_cases')->insertGetId(['practice_id' => $practice, 'practice_client_id' => $client, 'reference' => 'REF-'.fake()->unique()->numberBetween(1000, 999999),
            'title' => 'Test matter', 'case_type' => 'Civil', 'court' => 'District Court', 'parties' => 'A vs B', 'status' => 'active',
            'private_notes' => 'PRIVATE-NOTE-TEXT', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($assignees as $user) {
            DB::table('case_assignments')->insert(['legal_case_id' => $id, 'user_id' => $user->id, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }
}
