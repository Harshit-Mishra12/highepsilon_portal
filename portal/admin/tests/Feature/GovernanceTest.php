<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GovernanceTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    private function support(array $capabilities)
    {
        $user = $this->account('admin');
        $user->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode($capabilities)])->save();

        return $user;
    }

    private function pendingProfile(): int
    {
        $lawyer = $this->approvedLawyer();

        return DB::table('lawyer_profiles')->insertGetId(['user_id' => $lawyer->id, 'draft' => json_encode(['display_name' => 'Adv. Pending', 'city' => 'Agra', 'district' => 'Agra',
            'languages' => ['Hindi'], 'legal_areas' => ['Civil'], 'courts' => ['District'], 'qualifications' => 'LLB', 'experience_years' => 3, 'consultation_modes' => ['online'],
            'consultation_fee_minor' => 100, 'practice_summary' => null, 'public_phone' => null, 'office_address' => null]), 'status' => 'pending_review', 'consented_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_profile_review_publishes_exact_revision_and_rejects_stale(): void
    {
        Notification::fake();
        $id = $this->pendingProfile();
        $admin = $this->account('admin');
        $this->actingAs($admin)->get('/profiles')->assertOk()->assertSee('pending');
        $this->actingAs($admin)->get("/profiles/$id")->assertOk()->assertSee('Adv. Pending');
        $this->actingAs($admin)->post("/profiles/$id/decision", ['decision' => 'published', 'reason' => 'Fields checked', 'revision' => 2])->assertConflict();
        $this->actingAs($admin)->post("/profiles/$id/decision", ['decision' => 'published', 'reason' => 'Fields checked', 'revision' => '1'])->assertRedirect("/profiles/$id");
        $this->assertDatabaseHas('lawyer_profiles', ['id' => $id, 'status' => 'published', 'published_revision' => 1, 'city' => 'Agra']);
        $this->assertDatabaseHas('profile_reviews', ['lawyer_profile_id' => $id, 'decision' => 'published']);
    }

    public function test_support_staff_only_reach_granted_capabilities(): void
    {
        $staff = $this->support(['support']);
        $this->actingAs($staff)->get('/dashboard')->assertOk();
        foreach (['/applications', '/profiles', '/accounts', '/plans', '/audit', '/settings', '/staff'] as $url) {
            $this->actingAs($staff)->get($url)->assertForbidden();
        }
        $reviewer = $this->support(['review_lawyers']);
        $this->actingAs($reviewer)->get('/applications')->assertOk();
        $this->actingAs($reviewer)->get('/staff')->assertForbidden();
    }

    public function test_super_admin_creates_staff_with_password_setup_link(): void
    {
        Notification::fake();
        $admin = $this->account('admin');
        $this->actingAs($admin)->post('/staff', ['name' => 'Support One', 'email' => 'support@example.test', 'capabilities' => ['support']])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'support@example.test', 'admin_role' => 'support_executive', 'email_verified_at' => null]);
        $this->actingAs($admin)->post('/staff', ['name' => 'X', 'email' => 'y@example.test', 'capabilities' => ['everything']])->assertSessionHasErrors('capabilities.0');
        $staff = DB::table('users')->where('email', 'support@example.test')->value('id');
        $this->actingAs($admin)->post("/staff/$staff", ['capabilities' => ['view_audit'], 'status' => 'active'])->assertRedirect();
        $this->actingAs($admin)->post("/staff/{$admin->id}", ['capabilities' => [], 'status' => 'suspended'])->assertConflict();
    }

    public function test_settings_are_validated_and_audited(): void
    {
        $admin = $this->account('admin');
        $this->actingAs($admin)->post('/settings', ['official_ecourts_url' => 'not a url'])->assertSessionHasErrors('official_ecourts_url');
        $this->actingAs($admin)->post('/settings', ['official_ecourts_url' => 'https://ecourts.example.test', 'help_text' => 'Call us'])->assertRedirect();
        $this->assertDatabaseHas('platform_settings', ['key' => 'official_ecourts_url', 'value' => 'https://ecourts.example.test']);
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.updated']);
    }

    public function test_plan_terms_are_monthly_or_yearly_only(): void
    {
        $admin = $this->account('admin');
        $this->actingAs($admin)->post('/plans', ['name' => 'P', 'term' => 'quarterly', 'amount' => '100', 'lawyer_seats' => 5])->assertSessionHasErrors('term');
        $this->actingAs($admin)->post('/plans', ['name' => 'P', 'term' => 'yearly', 'amount' => '100', 'lawyer_seats' => 5])->assertRedirect();
    }
}
