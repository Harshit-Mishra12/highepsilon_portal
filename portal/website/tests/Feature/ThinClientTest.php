<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OmEpsilon\Platform\Api\ViewData;
use Tests\TestCase;

/** The Website is a thin front end: it keeps only the API token in its session and renders what the backend API returns. */
class ThinClientTest extends TestCase
{
    private const USER = ['id' => 7, 'name' => 'Asha Client', 'email' => 'asha@example.test', 'account_type' => 'client', 'account_status' => 'active',
        'public_id' => 'CLI-1', 'email_verified_at' => '2026-12-01T00:00:00+00:00', 'pending_email' => null];

    private const CHROME = ['settings' => ['privacy_policy_url' => 'https://example.test/privacy'], 'notices' => 3, 'messages' => 2, 'demo_practices' => []];

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform.api_url' => 'https://backend.test/api/v1']);
        DB::listen(fn ($query) => $this->fail('The Website must not query a database: '.$query->sql));
    }

    private function signedIn(): self
    {
        return $this->withSession(['backend.token' => 'secret-token', 'backend.user' => self::USER]);
    }

    public function test_sign_in_stores_only_the_backend_token_and_user(): void
    {
        Http::fake(['backend.test/api/v1/auth/login' => Http::response(['token' => '1|abc', 'user' => self::USER])]);
        $this->post('/login', ['email' => 'asha@example.test', 'password' => 'Secret12345678'])->assertRedirect('/dashboard')
            ->assertSessionHas('backend.token', '1|abc')->assertSessionMissing('password');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://backend.test/api/v1/auth/login' && $r['device_name'] === 'website');
        $this->assertAuthenticated();
    }

    public function test_failed_sign_in_shows_the_backend_validation_message(): void
    {
        Http::fake(['backend.test/*' => Http::response(['message' => 'x', 'errors' => ['email' => ['The credentials could not be verified.']]], 422)]);
        $this->from('/login')->post('/login', ['email' => 'asha@example.test', 'password' => 'wrong'])->assertRedirect('/login')
            ->assertSessionHasErrors('email')->assertSessionMissing('backend.token');
        $this->assertGuest();
    }

    public function test_pages_render_the_shared_view_from_api_page_data(): void
    {
        Http::fake(['backend.test/api/v1/support*' => Http::response(['__page' => 'view', 'view' => 'platform::support', 'user' => self::USER, 'chrome' => self::CHROME,
            'data' => ViewData::export(['tickets' => new \Illuminate\Pagination\LengthAwarePaginator(collect([(object) ['id' => 4, 'subject' => 'Upload stuck',
                'category' => 'files', 'status' => 'open']]), 1, 20, 1), 'categories' => ['files' => 'Files and sharing']])])]);
        $this->signedIn()->get('/support')->assertOk()->assertSee('Upload stuck')->assertSee('<meta name="referrer" content="same-origin">', false)->assertSee('Files and sharing')
            ->assertSee('https://example.test/privacy', false)->assertSee('<span class="badge">3</span>', false);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer secret-token') && $r->hasHeader('X-Om-Page', '1'));
    }

    public function test_redirect_and_validation_results_behave_like_normal_forms(): void
    {
        Http::fakeSequence('backend.test/*')
            ->push(['__page' => 'redirect', 'to' => '/support/9', 'flash' => 'Ticket created.', 'user' => self::USER, 'chrome' => self::CHROME])
            ->push(['message' => 'Invalid', 'errors' => ['subject' => ['The subject field is required.']]], 422);
        $this->signedIn()->post('/support', ['category' => 'files', 'subject' => 'Help', 'body' => 'x'])->assertRedirect('/support/9')->assertSessionHas('status', 'Ticket created.');
        $this->signedIn()->from('/support')->post('/support', ['body' => 'x'])->assertRedirect('/support')->assertSessionHasErrors('subject');
    }

    public function test_backend_learns_the_previous_page_even_without_a_browser_referer(): void
    {
        Http::fake(['backend.test/*' => Http::response(['__page' => 'redirect', 'to' => '/practices/1/clients', 'flash' => 'Saved.', 'user' => self::USER, 'chrome' => self::CHROME])]);
        $this->signedIn()->withSession(['_previous' => ['url' => 'http://localhost/practices/1/clients']])
            ->post('/practices/1/clients', ['name' => 'A'])->assertRedirect('/practices/1/clients');
        Http::assertSent(fn (Request $r) => $r->hasHeader('Referer', 'http://localhost/practices/1/clients'));
    }

    public function test_files_and_uploads_pass_through(): void
    {
        Http::fake(['backend.test/api/v1/files/5' => Http::response('%PDF-1.4 bytes', 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="a.pdf"']),
            'backend.test/api/v1/files' => Http::response(['__page' => 'redirect', 'to' => '/files', 'flash' => 'Uploaded.', 'user' => self::USER, 'chrome' => self::CHROME])]);
        $this->signedIn()->get('/files/5')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4 bytes');
        $this->signedIn()->post('/files', ['file' => UploadedFile::fake()->createWithContent('brief.pdf', '%PDF-1.4'), 'tags' => ['a', 'b']])->assertRedirect('/files');
        Http::assertSent(fn (Request $r) => $r->isMultipart() && collect($r->data())->contains(fn ($part) => ($part['filename'] ?? null) === 'brief.pdf')
            && collect($r->data())->contains(fn ($part) => $part['name'] === 'tags[1]' && $part['contents'] === 'b'));
    }

    public function test_expired_token_signs_out_and_errors_show_backend_message(): void
    {
        Http::fakeSequence('backend.test/*')->push(['message' => 'Unauthenticated.'], 401)->push(['message' => 'Your role does not permit this action.'], 403);
        $this->signedIn()->get('/practices')->assertRedirect('/login')->assertSessionMissing('backend.token');
        $this->signedIn()->get('/practices/1/team')->assertForbidden()->assertSee('Your role does not permit this action.');
    }

    public function test_chat_ajax_and_realtime_auth_are_relayed_as_data(): void
    {
        Http::fake(['backend.test/api/v1/messages/3/poll*' => Http::response(['messages' => [['id' => 1, 'body' => 'Hi']]]),
            'backend.test/api/v1/broadcasting/auth' => Http::response(['auth' => 'key:signature'])]);
        $this->signedIn()->getJson('/messages/3/poll?after=0')->assertOk()->assertJsonPath('messages.0.body', 'Hi');
        $this->signedIn()->postJson('/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => 'private-conversation.3'])->assertOk()->assertJsonPath('auth', 'key:signature');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/messages/3/poll?after=0') && ! $r->hasHeader('X-Om-Page'));
    }

    public function test_sign_out_revokes_the_token(): void
    {
        Http::fake(['backend.test/api/v1/auth/logout' => Http::response(['message' => 'Signed out.'])]);
        $this->signedIn()->post('/logout')->assertRedirect('/login')->assertSessionMissing('backend.token');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://backend.test/api/v1/auth/logout' && $r->hasHeader('Authorization', 'Bearer secret-token'));
    }
}
