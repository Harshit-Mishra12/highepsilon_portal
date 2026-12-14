<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Support\LawyerOnboarding;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

class LawyerOnboardingTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** "state" of each of the seven steps, in order. */
    private function states(array $journey): string
    {
        return implode(' ', array_column($journey['steps'], 'state'));
    }

    public function test_steps_follow_the_lawyer_from_registration_to_being_visible(): void
    {
        $lawyer = $this->account('lawyer', verified: false);
        $journey = LawyerOnboarding::for($lawyer);
        $this->assertSame('current todo todo todo todo todo todo', $this->states($journey));

        $lawyer = $this->account('lawyer');
        $this->assertSame('done current todo todo todo todo todo', $this->states(LawyerOnboarding::for($lawyer)));
        $this->actingAs($lawyer)->get('/dashboard')->assertOk()->assertSee('1 of 7 steps done')->assertSee('Your next step: Submit professional details');

        $application = $this->application($lawyer);
        $this->assertSame('done done current todo todo todo todo', $this->states(LawyerOnboarding::for($lawyer)));

        $file = DB::table('credential_files')->insertGetId(['lawyer_application_id' => $application, 'revision' => 1, 'path' => 'credentials/x.pdf',
            'original_name' => 'x.pdf', 'scan_status' => 'pending_scan', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('done done waiting todo todo todo todo', $this->states(LawyerOnboarding::for($lawyer)));
        DB::table('credential_files')->where('id', $file)->update(['scan_status' => 'clean']);
        $journey = LawyerOnboarding::for($lawyer);
        $this->assertSame('done done done waiting todo todo todo', $this->states($journey));
        $this->assertSame('/profile', $journey['action']['web']);

        DB::table('lawyer_applications')->where('id', $application)->update(['status' => 'more_information', 'review_reason' => 'Upload a clearer copy']);
        $journey = LawyerOnboarding::for($lawyer);
        $this->assertSame('done attention done todo todo todo todo', $this->states($journey));
        $this->assertStringContainsString('Upload a clearer copy', $journey['hint']);

        DB::table('lawyer_applications')->where('id', $application)->update(['status' => 'approved']);
        $this->assertSame('done done done done current todo todo', $this->states(LawyerOnboarding::for($lawyer)));

        $this->actingAs($lawyer)->post('/profile', ['display_name' => 'Adv. Steps', 'city' => 'Lucknow', 'district' => 'Lucknow', 'languages' => 'Hindi',
            'legal_areas' => 'Civil', 'courts' => 'District Court', 'qualifications' => 'LLB', 'experience_years' => 3,
            'consultation_modes' => ['phone'], 'consultation_fee' => '500'])->assertRedirect();
        $this->assertSame('done done done done done current todo', $this->states(LawyerOnboarding::for($lawyer)));
        $this->get('/profile')->assertOk()->assertSee('Your next step: Submit your profile for review');

        $this->post('/profile/submit', ['revision' => 1, 'publication_consent' => '1'])->assertRedirect();
        $this->assertSame('done done done done done done waiting', $this->states(LawyerOnboarding::for($lawyer)));

        $profile = DB::table('lawyer_profiles')->where('user_id', $lawyer->id);
        $profile->update(['status' => 'changes_requested', 'review_reason' => 'Add your court']);
        $this->assertSame('done done done done attention todo todo', $this->states(LawyerOnboarding::for($lawyer)));

        $profile->update(['status' => 'published', 'published' => $profile->value('draft'), 'published_revision' => 1]);
        $journey = LawyerOnboarding::for($lawyer);
        $this->assertTrue($journey['visible']);
        $this->assertSame(7, $journey['done']);
        $this->assertSame('/availability', $journey['action']['web']);
        $this->get('/dashboard')->assertOk()->assertSee('Clients can find you');

        $profile->update(['visible' => false]);
        $journey = LawyerOnboarding::for($lawyer);
        $this->assertFalse($journey['visible']);
        $this->assertSame('Your profile is hidden', $journey['headline']);
    }

    public function test_clients_get_no_steps(): void
    {
        $this->actingAs($this->account('client'))->get('/dashboard')->assertOk()->assertDontSee('Getting listed');
    }
}
