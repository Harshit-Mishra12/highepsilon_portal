<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSurfaceTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    public function test_admin_is_a_blade_application_with_no_public_registration(): void
    {
        $this->get('/login')->assertOk()->assertSee('Platform Administration')->assertDontSee('/portal/assets');
        $this->postJson('/register', [])->assertNotFound();
        $this->postJson('/api/admin/v1/register', [])->assertNotFound();
        $this->get('/register/client')->assertNotFound();
    }

    public function test_clients_and_lawyers_cannot_log_into_admin(): void
    {
        foreach (['client', 'lawyer'] as $type) {
            $user = $this->account($type);
            $this->postJson('/api/admin/v1/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
            $this->assertGuest();
        }
    }

    public function test_non_admin_sessions_cannot_access_admin_even_if_injected(): void
    {
        $this->actingAs($this->account('client'))->getJson('/dashboard')->assertForbidden();
        $this->getJson('/api/admin/v1/admin/applications')->assertForbidden();
    }

    public function test_admin_login_and_queue_render_without_javascript(): void
    {
        $user = $this->account('admin');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('Platform overview');
        $this->get('/applications')->assertOk()->assertSee('Lawyer review queue');
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_approval_requires_clean_credentials_and_preserves_identity(): void
    {
        Storage::fake('local');
        $lawyer = $this->account();
        $lawyer->forceFill(['public_id' => 'LAW-TEST'])->save();
        $id = $this->application($lawyer);
        $this->actingAs($this->account('admin'));
        $data = ['decision' => 'approved', 'reason' => 'Verified under the synthetic test checklist.', 'revision' => 1];
        $this->postJson("/api/admin/v1/admin/applications/$id/decision", $data)->assertConflict();
        DB::table('credential_files')->insert(['lawyer_application_id' => $id, 'revision' => 1, 'path' => 'test.pdf', 'original_name' => 'test.pdf', 'scan_status' => 'clean']);
        $this->postJson("/api/admin/v1/admin/applications/$id/decision", $data)->assertOk();
        $this->assertDatabaseHas('lawyer_applications', ['id' => $id, 'status' => 'approved']);
        $this->assertSame('LAW-TEST', $lawyer->fresh()->public_id);
        $this->assertDatabaseHas('audit_events', ['action' => 'lawyer.approved', 'subject_id' => (string) $id]);
    }

    public function test_stale_review_does_not_overwrite_decision_and_history_is_visible(): void
    {
        $id = $this->application($this->account());
        $this->actingAs($this->account('admin'));
        $data = ['decision' => 'more_information', 'reason' => 'Correct the enrolment information.', 'revision' => 1];
        $this->postJson("/api/admin/v1/admin/applications/$id/decision", $data)->assertOk();
        $this->postJson("/api/admin/v1/admin/applications/$id/decision", $data)->assertConflict();
        $this->get('/applications/'.$id)->assertOk()->assertSee('Review history')->assertSee($data['reason']);
        $this->assertDatabaseCount('application_reviews', 1);
    }

    public function test_admin_cannot_submit_lawyer_application(): void
    {
        $this->actingAs($this->account('admin'))->postJson('/api/v1/lawyer/application', [])->assertForbidden(); // admin accounts cannot use the public API
    }

    public function test_unscanned_credentials_cannot_be_downloaded(): void
    {
        $id = $this->application($this->account());
        $file = DB::table('credential_files')->insertGetId(['lawyer_application_id' => $id, 'revision' => 1, 'path' => 'pending.pdf', 'original_name' => 'pending.pdf', 'scan_status' => 'pending_scan']);
        $this->actingAs($this->account('admin'))->getJson('/credentials/'.$file.'/download')->assertConflict();
    }

    public function test_html_review_form_redirects_to_the_application_after_approval(): void
    {
        $id = $this->application($this->account());
        DB::table('credential_files')->insert(['lawyer_application_id' => $id, 'revision' => 1,
            'path' => 'synthetic.pdf', 'original_name' => 'synthetic.pdf', 'scan_status' => 'clean']);
        $this->actingAs($this->account('admin'))->post('/applications/'.$id.'/decision', [
            'decision' => 'approved', 'reason' => 'Reject stale form revision without changing state.', 'revision' => '2',
        ])->assertConflict();
        $this->post('/applications/'.$id.'/decision', [
            'decision' => 'approved', 'reason' => 'Synthetic approval route regression test.', 'revision' => '1',
        ])->assertRedirect('/applications/'.$id);
        $this->get('/applications/'.$id)->assertOk()->assertSee('approved');
    }
}
