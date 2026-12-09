<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use OmEpsilon\Platform\Events\MessagePosted;
use OmEpsilon\Platform\Notifications\AccountLink;
use OmEpsilon\Platform\Support\Chat;
use OmEpsilon\Platform\Testing\FoundationFixtures;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

class ChatSupportAccountTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function chatSetup(): array
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $record = $this->clientRecord($practice, $client);
        $lawyer = $this->member($practice, 'junior_lawyer');
        $case = $this->caseFor($practice, $record, [$lawyer]);

        return [$owner, $practice, $client, $record, $lawyer, $case];
    }

    public function test_client_conversation_membership_follows_link_and_assignment(): void
    {
        Event::fake([MessagePosted::class]);
        [$owner, $practice, $client, $record, $lawyer, $case] = $this->chatSetup();
        $this->actingAs($client)->post("/messages/start/$record")->assertRedirect();
        $conversation = DB::table('conversations')->value('id');
        $this->actingAs($lawyer)->get("/messages/$conversation")->assertOk();
        $this->actingAs($this->member($practice, 'clerk'))->get("/messages/$conversation")->assertNotFound();
        $this->actingAs($this->account('client'))->get("/messages/$conversation")->assertNotFound();

        $key = (string) Str::uuid();
        $this->actingAs($client)->postJson("/messages/$conversation", ['body' => 'Hello <b>team</b>', 'client_message_id' => $key])->assertOk()->assertJsonPath('message.mine', true);
        $this->actingAs($client)->postJson("/messages/$conversation", ['body' => 'Hello <b>team</b>', 'client_message_id' => $key])->assertOk();
        $this->assertSame(1, DB::table('messages')->count());
        Event::assertDispatched(MessagePosted::class, 1);
        $this->assertSame(1, Chat::unread($lawyer->id));
        $this->actingAs($lawyer)->getJson("/messages/$conversation/poll?after=0")->assertOk()->assertJsonPath('messages.0.body', 'Hello <b>team</b>');
        $this->assertSame(0, Chat::unread($lawyer->id));
        $this->actingAs($lawyer)->get("/messages/$conversation")->assertSee('Hello &lt;b&gt;team&lt;/b&gt;', false);

        // Removing the assignment removes access immediately; history stays with the conversation.
        DB::table('case_assignments')->where('legal_case_id', $case)->update(['active' => false]);
        $this->actingAs($lawyer)->getJson("/messages/$conversation/poll")->assertNotFound();
        $this->actingAs($owner)->get("/messages/$conversation")->assertOk()->assertSee('Hello');
        // An unlinked client loses access.
        DB::table('practice_clients')->where('id', $record)->update(['linked_at' => null]);
        $this->actingAs($client)->get("/messages/$conversation")->assertNotFound();
    }

    public function test_attachments_are_limited_to_permitted_clean_files(): void
    {
        Event::fake([MessagePosted::class]);
        [$owner, $practice, $client, $record, , $case] = $this->chatSetup();
        $conversation = Chat::forClient($record, $owner->id)->id;
        $mine = DB::table('stored_files')->insertGetId(['owner_id' => $owner->id, 'practice_id' => $practice, 'legal_case_id' => $case, 'scope' => 'case', 'source' => 'upload',
            'path' => 'files/x.pdf', 'original_name' => 'brief.pdf', 'mime' => 'application/pdf', 'size' => 10, 'sha256' => str_repeat('a', 64), 'scan_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->postJson("/messages/$conversation", ['stored_file_id' => $mine, 'client_message_id' => (string) Str::uuid()])->assertStatus(422);
        DB::table('stored_files')->update(['scan_status' => 'clean']);
        $this->actingAs($owner)->postJson("/messages/$conversation", ['stored_file_id' => $mine, 'client_message_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('message.file.name', 'brief.pdf');
        $other = $this->account('client');
        $foreign = DB::table('stored_files')->insertGetId(['owner_id' => $other->id, 'scope' => 'personal', 'source' => 'upload', 'path' => 'files/y.pdf', 'original_name' => 'y.pdf',
            'mime' => 'application/pdf', 'size' => 10, 'sha256' => str_repeat('b', 64), 'scan_status' => 'clean', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($client)->postJson("/messages/$conversation", ['stored_file_id' => $foreign, 'client_message_id' => (string) Str::uuid()])->assertStatus(422);
    }

    public function test_firm_groups_are_managed_by_firm_administrators(): void
    {
        Event::fake([MessagePosted::class]);
        [$owner, $practice, , , $lawyer] = $this->chatSetup();
        $clerk = $this->member($practice, 'clerk');
        $this->actingAs($lawyer)->post("/practices/$practice/groups", ['title' => 'Nope', 'members' => [$clerk->id]])->assertForbidden();
        $this->actingAs($owner)->post("/practices/$practice/groups", ['title' => 'Litigation', 'members' => [$lawyer->id]])->assertRedirect();
        $group = DB::table('conversations')->where('type', 'firm_group')->value('id');
        $this->actingAs($lawyer)->get("/messages/$group")->assertOk();
        $this->actingAs($clerk)->get("/messages/$group")->assertNotFound();
        $this->actingAs($owner)->post("/practices/$practice/groups/$group/members", ['members' => [$clerk->id]])->assertRedirect();
        $this->actingAs($clerk)->get("/messages/$group")->assertOk();
        $this->actingAs($lawyer)->get("/messages/$group")->assertNotFound();
    }

    public function test_support_tickets_are_private_to_the_requester(): void
    {
        $client = $this->account('client');
        $this->actingAs($client)->post('/support', ['category' => 'files', 'subject' => 'Upload stuck', 'body' => 'It stays pending'])->assertRedirect();
        $ticket = DB::table('support_tickets')->value('id');
        $this->actingAs($client)->get("/support/$ticket")->assertOk()->assertSee('It stays pending');
        $this->actingAs($this->account('client'))->get("/support/$ticket")->assertNotFound();
        $this->actingAs($client)->post("/support/$ticket", ['body' => 'More detail'])->assertRedirect();
        $this->assertSame(2, DB::table('support_replies')->count());
    }

    public function test_email_change_needs_password_and_confirmation_from_the_new_address(): void
    {
        $user = $this->account('client');
        $user->forceFill(['password' => Hash::make('correct-horse-1')])->save();
        $old = $user->email;
        $this->actingAs($user)->post('/account/email', ['email' => 'new@example.test', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->actingAs($user)->post('/account/email', ['email' => 'new@example.test', 'current_password' => 'correct-horse-1'])->assertRedirect();
        $this->assertSame($old, $user->fresh()->email);
        Notification::assertSentOnDemand(AccountLink::class);
        $url = \OmEpsilon\Platform\Api\Links::websitePath(URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('new@example.test')], absolute: false));
        $this->get($url)->assertRedirect();
        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->get($url)->assertForbidden();
    }

    public function test_public_deletion_request_needs_email_confirmation_and_does_not_reveal_accounts(): void
    {
        $user = $this->account('client');
        $this->post('/account-deletion', ['email' => 'nobody@example.test'])->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseCount('deletion_requests', 0);
        $this->post('/account-deletion', ['email' => $user->email])->assertRedirect()->assertSessionHas('status');
        $request = DB::table('deletion_requests')->first();
        $this->assertSame('requested', $request->status);
        Notification::assertSentTo($user, AccountLink::class);
        $this->post("/account-deletion/confirm/{$request->id}", ['confirm_deletion' => '1'])->assertForbidden();
        $url = \OmEpsilon\Platform\Api\Links::websitePath(URL::temporarySignedRoute('account.deletion.confirm', now()->addHour(), ['deletion' => $request->id], absolute: false));
        $this->get($url)->assertOk();
        $this->post($url, ['confirm_deletion' => '1'])->assertRedirect();
        $this->assertSame('verified', DB::table('deletion_requests')->value('status'));
    }

    public function test_signed_in_deletion_request_and_closed_accounts_cannot_sign_in(): void
    {
        $user = $this->account('client');
        $user->forceFill(['password' => Hash::make('correct-horse-1')])->save();
        $this->actingAs($user)->post('/account/deletion', ['current_password' => 'correct-horse-1', 'confirm_deletion' => '1'])->assertRedirect();
        $this->assertSame('verified', DB::table('deletion_requests')->value('status'));
        $this->actingAs($user)->post('/account/deletion', ['current_password' => 'correct-horse-1', 'confirm_deletion' => '1'])->assertStatus(409);
        DB::table('users')->where('id', $user->id)->update(['account_status' => 'closed']);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct-horse-1'])->assertUnprocessable();
        $plain = $user->createToken('old')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
    }
}
