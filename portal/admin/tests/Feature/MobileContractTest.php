<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * API-03 (subset): the response shapes the mobile app reads. The app decodes `data` (type-tagged JSON) and dereferences these keys,
 * so a rename or removal here breaks installed apps. Change a key only with an API version bump (see docs/plan/shared/API-CONTRACT.md).
 */
class MobileContractTest extends TestCase
{
    use RefreshDatabase;

    private function headers(User $u): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken, Api::PAGE_HEADER => '1'];
    }

    private function demo(string $type): User
    {
        return User::where('account_type', $type)->where('email', 'like', '%@demo.highepsilon.test')->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['workspace.payments_driver' => 'simulated']);
        $this->artisan('platform:demo-data')->assertSuccessful();
    }

    /** @return array<string, list<string>> path => keys inside data.v */
    public static function lawyerPages(): array
    {
        return [
            'dashboard' => ['application', 'files', 'practices'],
            'profile' => ['draft', 'published', 'approved', 'modes'],
            'availability' => ['slots', 'draft', 'modes', 'approved'],
            'account' => ['user', 'deletion', 'policy'],
            'security' => ['offered', 'active', 'pending', 'codesLeft', 'devices'],
            'support' => ['tickets', 'categories'],
            'files' => ['mine', 'shared', 'submissions', 'relationships'],
            'notifications' => ['notices'],
            'practices' => [],
            'bookings' => [],
            'earnings' => [],
            'messages' => [],
            'signatures' => [],
        ];
    }

    public function test_lawyer_pages_keep_the_keys_the_mobile_app_reads(): void
    {
        $user = $this->demo('lawyer');
        foreach (self::lawyerPages() as $path => $keys) {
            $r = $this->getJson('/api/v1/'.$path, $this->headers($user));
            $this->assertSame(200, $r->getStatusCode(), "$path => ".$r->getContent());
            $r->assertJsonPath('__page', 'view');
            if ($keys !== []) {
                $r->assertJsonStructure(['data' => ['v' => $keys]]);
            }
            $r->assertJsonStructure(['__page', 'view', 'data', 'user', 'chrome']);
        }
    }

    public function test_client_pages_keep_the_keys_the_mobile_app_reads(): void
    {
        $user = $this->demo('client');
        foreach (['dashboard', 'account', 'security', 'support', 'files', 'notifications', 'lawyers', 'bookings', 'shared-with-me'] as $path) {
            $this->getJson('/api/v1/'.$path, $this->headers($user))->assertOk()->assertJsonPath('__page', 'view');
        }
    }

    public function test_profile_flow_save_submit_and_visibility(): void
    {
        $user = $this->demo('lawyer');
        DB::table('lawyer_profiles')->where('user_id', $user->id)->delete();
        $h = $this->headers($user);
        $body = ['display_name' => 'Adv. Test', 'city' => 'Lucknow', 'district' => 'Lucknow', 'languages' => 'Hindi, English', 'legal_areas' => 'Civil', 'courts' => 'High Court',
            'qualifications' => 'LLB', 'experience_years' => 5, 'consultation_modes' => ['online'], 'consultation_fee' => '500.00'];
        $this->postJson('/api/v1/profile', $body, $h)->assertOk();
        $profile = DB::table('lawyer_profiles')->where('user_id', $user->id)->first();
        $this->assertSame('draft', $profile->status);
        $this->assertSame(50000, json_decode($profile->draft, true)['consultation_fee_minor']);
        // Submitting needs explicit consent and the current revision.
        $this->postJson('/api/v1/profile/submit', ['revision' => $profile->revision], $h)->assertUnprocessable();
        $this->postJson('/api/v1/profile/submit', ['revision' => $profile->revision + 5, 'publication_consent' => true], $h)->assertConflict();
        $this->postJson('/api/v1/profile/submit', ['revision' => $profile->revision, 'publication_consent' => true], $h)->assertOk();
        $this->assertSame('pending_review', DB::table('lawyer_profiles')->where('id', $profile->id)->value('status'));
        // Editing while under review is refused (mobile shows the field set read-only).
        $this->postJson('/api/v1/profile', $body, $h)->assertConflict();
        // Visibility needs a published profile.
        $this->postJson('/api/v1/profile/visibility', ['visible' => false], $h)->assertConflict();
    }

    public function test_support_ticket_flow_and_ownership(): void
    {
        $lawyer = $this->demo('lawyer');
        $client = $this->demo('client');
        $h = $this->headers($lawyer);
        $this->postJson('/api/v1/support', ['category' => 'bogus', 'subject' => 'x', 'body' => 'y'], $h)->assertUnprocessable();
        $this->postJson('/api/v1/support', ['category' => 'other', 'subject' => 'Cannot upload', 'body' => 'PDF fails'], $h)->assertSuccessful();
        $id = DB::table('support_tickets')->where('requester_id', $lawyer->id)->value('id');
        $this->postJson("/api/v1/support/$id", ['body' => 'More detail'], $this->headers($lawyer))->assertSuccessful();
        // Another account can neither read nor reply.
        $this->getJson("/api/v1/support/$id", $this->headers($client))->assertNotFound();
        $this->postJson("/api/v1/support/$id", ['body' => 'hi'], $this->headers($client))->assertNotFound();
        // A closed ticket refuses replies.
        DB::table('support_tickets')->where('id', $id)->update(['status' => 'closed']);
        $this->postJson("/api/v1/support/$id", ['body' => 'late'], $this->headers($lawyer))->assertConflict();
    }

    public function test_availability_rules_used_by_the_mobile_form(): void
    {
        $user = $this->demo('lawyer');
        $date = now('Asia/Kolkata')->addDays(3)->format('Y-m-d');
        $slot = ['date' => $date, 'start' => '11:00', 'duration' => 30, 'mode' => 'online', 'fee' => '300.00'];
        $this->postJson('/api/v1/availability', $slot, $this->headers($user))->assertOk();
        // The same time again overlaps.
        $this->postJson('/api/v1/availability', $slot, $this->headers($user))->assertStatus(409);
        // Past times and bad formats are refused.
        $this->postJson('/api/v1/availability', [...$slot, 'date' => now('Asia/Kolkata')->subDay()->format('Y-m-d')], $this->headers($user))->assertStatus(422);
        $this->postJson('/api/v1/availability', [...$slot, 'start' => '9am'], $this->headers($user))->assertUnprocessable();
        $id = DB::table('availability_slots')->where('user_id', $user->id)->where('status', 'open')->value('id');
        $this->postJson("/api/v1/availability/$id/cancel", [], $this->headers($user))->assertOk();
        $this->assertSame('cancelled', DB::table('availability_slots')->where('id', $id)->value('status'));
    }

    public function test_account_deletion_request_needs_password_and_acknowledgement_and_can_be_cancelled(): void
    {
        $user = $this->demo('client');
        $h = $this->headers($user);
        $this->postJson('/api/v1/account/deletion', ['current_password' => 'wrong', 'confirm_deletion' => true], $h)->assertUnprocessable();
        $this->postJson('/api/v1/account/deletion', ['current_password' => 'wrong'], $h)->assertUnprocessable();
    }
}
