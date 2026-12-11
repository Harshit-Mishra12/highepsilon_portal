<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SupportLifecycleTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_support_staff_work_the_queue_and_only_support_staff_can_be_assigned(): void
    {
        $client = $this->account('client');
        $ticket = DB::table('support_tickets')->insertGetId(['requester_id' => $client->id, 'category' => 'files', 'subject' => 'Help', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $support = $this->account('admin');
        $support->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['support'])])->save();
        $other = $this->account('admin');
        $other->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['view_audit'])])->save();
        $this->actingAs($other)->get('/support')->assertForbidden();
        $this->actingAs($support)->get('/support')->assertOk()->assertSee('Help');
        $this->actingAs($support)->post("/support/$ticket", ['status' => 'in_progress', 'assigned_to' => $other->id])->assertStatus(422);
        $this->actingAs($support)->post("/support/$ticket", ['status' => 'resolved', 'assigned_to' => $support->id, 'body' => 'Fixed it'])->assertRedirect();
        $this->assertDatabaseHas('support_tickets', ['id' => $ticket, 'status' => 'resolved', 'assigned_to' => $support->id]);
        $this->assertDatabaseHas('platform_notices', ['user_id' => $client->id]);
    }

    public function test_staff_can_reply_only_when_the_ticket_is_assigned_to_them(): void
    {
        $client = $this->account('client');
        $ticket = DB::table('support_tickets')->insertGetId(['requester_id' => $client->id, 'category' => 'files', 'subject' => 'Help', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $a = $this->account('admin');
        $a->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['support'])])->save();
        $b = $this->account('admin');
        $b->forceFill(['admin_role' => 'support_executive', 'admin_capabilities' => json_encode(['support'])])->save();
        $this->actingAs($a)->post("/support/$ticket", ['status' => 'in_progress', 'assigned_to' => $a->id])->assertRedirect();
        $this->actingAs($b)->post("/support/$ticket", ['status' => 'in_progress', 'assigned_to' => $a->id, 'body' => 'Not mine'])->assertForbidden();
        $this->actingAs($b)->post("/support/$ticket", ['status' => 'in_progress', 'body' => 'Unassigned reply'])->assertForbidden();
        $this->assertDatabaseMissing('support_replies', ['support_ticket_id' => $ticket, 'author_id' => $b->id]);
        $this->actingAs($a)->post("/support/$ticket", ['status' => 'in_progress', 'assigned_to' => $a->id, 'body' => 'On it'])->assertRedirect();
        $this->assertDatabaseHas('support_replies', ['support_ticket_id' => $ticket, 'author_id' => $a->id]);
    }

    public function test_completing_a_verified_deletion_closes_the_account_and_revokes_access(): void
    {
        $admin = $this->account('admin');
        $client = $this->account('client');
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $client->id, 'payload' => '', 'last_activity' => time()]);
        $requested = DB::table('deletion_requests')->insertGetId(['user_id' => $client->id, 'channel' => 'web_public', 'status' => 'requested', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->post("/deletion-requests/$requested", ['decision' => 'completed', 'resolution' => 'Processed per request.'])->assertStatus(409);
        DB::table('deletion_requests')->update(['status' => 'verified', 'verified_at' => now()]);
        $this->actingAs($admin)->get('/deletion-requests')->assertOk()->assertSee($client->email);
        $this->actingAs($admin)->post("/deletion-requests/$requested", ['decision' => 'completed', 'resolution' => 'Processed per request.'])->assertRedirect();
        $this->assertSame('closed', DB::table('users')->where('id', $client->id)->value('account_status'));
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-1']);
        $this->assertDatabaseHas('account_actions', ['user_id' => $client->id, 'status' => 'closed']);
        $this->assertDatabaseHas('audit_events', ['action' => 'account.deletion_completed']);
    }
}
