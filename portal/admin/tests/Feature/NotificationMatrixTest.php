<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Jobs\SendPush;
use HighEpsilon\Platform\Payments\Settlement;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

/**
 * PL-05: every email and alert, driven through the real action, with the mail really rendered (array transport).
 * For each case: the right person gets the in-app notice, a push job and, unless it is push-only, an email.
 */
class NotificationMatrixTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    private const ADMIN = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        config(['workspace.payments_driver' => 'simulated', 'workspace.simulator_autopay' => false,
            'workspace.push_driver' => 'fake', 'workspace.email_notices' => true]);
        Bus::fake([SendPush::class]);
    }

    /** @return list<Email> */
    private function mails(?string $to = null): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage())
            ->filter(fn (Email $m) => $to === null || $m->getTo()[0]->getAddress() === $to)->values()->all();
    }

    private function mailed(string $to, string $subject, ?string $contains = null): string
    {
        foreach ($this->mails($to) as $mail) {
            $body = html_entity_decode((string) $mail->getTextBody(), ENT_QUOTES);
            if (str_contains((string) $mail->getSubject(), $subject) && ($contains === null || str_contains($body, $contains))) {
                foreach (['SECRET', 'PRIVATE-NOTE-TEXT', 'A vs B'] as $private) {
                    $this->assertStringNotContainsString($private, $body);
                }

                return $body;
            }
        }
        $this->fail("No email '$subject' ($contains) to $to. Got: ".implode(' | ', array_map(fn ($m) => $m->getSubject(), $this->mails($to))));
    }

    private function alerted(object $user, string $keyPrefix, bool $email = true): void
    {
        $notice = DB::table('platform_notices')->where('user_id', $user->id)->where('event_key', 'like', $keyPrefix.'%')->orderByDesc('id')->first();
        $this->assertNotNull($notice, "No in-app alert '$keyPrefix' for user {$user->id}");
        Bus::assertDispatched(SendPush::class, fn (SendPush $job) => $job->userId === $user->id && $job->noticeId === $notice->id);
        if ($email) {
            $this->mailed($user->email, 'HighEpsilon notification', $notice->title);
        }
    }

    public function test_account_emails(): void
    {
        // Sign-up, resend and password reset.
        $token = $this->postJson('/api/v1/auth/register', ['name' => 'New Client', 'email' => 'new@example.test', 'mobile' => '9999999999',
            'password' => 'Str0ng-Pass-123!', 'password_confirmation' => 'Str0ng-Pass-123!', 'account_type' => 'client'])->assertCreated()->json('token');
        $this->assertCount(1, $this->mails('new@example.test'));
        $this->assertStringContainsString('/email/verify/', (string) $this->mails('new@example.test')[0]->getTextBody());
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/verification/resend', [], ['Authorization' => "Bearer $token"])->assertSuccessful();
        $this->assertCount(2, $this->mails('new@example.test'));
        $this->app['auth']->forgetGuards();

        $user = $this->account('client');
        $this->postJson('/api/v1/forgot-password', ['email' => $user->email])->assertSuccessful();
        $this->assertStringContainsString('/reset-password/', (string) ($this->mails($user->email)[0] ?? null)?->getTextBody());

        // Email change: link to the new address, warning to the old one.
        $user->forceFill(['password' => 'correct-horse-1'])->save();
        $this->actingAs($user)->post('/account/email', ['email' => 'changed@example.test', 'current_password' => 'correct-horse-1'])->assertRedirect();
        $this->mailed('changed@example.test', 'Confirm your new email address');
        $this->mailed($user->email, 'Email change requested');

        // Public deletion page, then the Admin decision.
        $leaver = $this->account('client');
        $this->app['auth']->forgetGuards();
        $this->post('/account-deletion', ['email' => $leaver->email])->assertRedirect();
        $this->mailed($leaver->email, 'Confirm your account deletion request');
    }

    public function test_admin_decisions_are_emailed(): void
    {
        $admin = $this->account('admin');
        foreach (['approved' => 'was approved', 'rejected' => 'was not approved', 'more_information' => 'needs more information'] as $decision => $text) {
            $lawyer = $this->account('lawyer');
            $application = $this->application($lawyer);
            DB::table('credential_files')->insert(['lawyer_application_id' => $application, 'revision' => 1, 'path' => "credentials/$application", 'original_name' => 'id.pdf', 'scan_status' => 'clean', 'created_at' => now(), 'updated_at' => now()]);
            $this->actingAs($admin)->post(self::ADMIN."/applications/$application/decision", ['decision' => $decision, 'reason' => 'SECRET reason text', 'revision' => 1])->assertRedirect();
            $this->alerted($lawyer, "application.$application.");
            $this->mailed($lawyer->email, 'HighEpsilon notification', $text);
        }

        $client = $this->account('client');
        $state = self::ADMIN."/accounts/{$client->id}/state";
        $this->actingAs($admin)->post($state, ['status' => 'suspended', 'previous_status' => 'active', 'reason' => 'SECRET internal reason'])->assertRedirect();
        $this->mailed($client->email, 'suspended');
        $this->actingAs($admin)->post($state, ['status' => 'active', 'previous_status' => 'suspended', 'reason' => 'SECRET internal reason'])->assertRedirect();
        $this->mailed($client->email, 'reactivated');

        foreach (['completed' => 'Your account was closed', 'rejected' => 'was not completed'] as $decision => $subject) {
            $leaver = $this->account('client');
            $id = DB::table('deletion_requests')->insertGetId(['user_id' => $leaver->id, 'channel' => 'web', 'status' => 'verified', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $this->actingAs($admin)->post(self::ADMIN."/deletion-requests/$id", ['decision' => $decision, 'resolution' => 'Processed per request.'])->assertRedirect();
            $this->mailed($leaver->email, $subject);
        }

        // A new support staff member gets a link to set their password.
        $this->actingAs($admin)->post(self::ADMIN.'/staff', ['name' => 'Support One', 'email' => 'support1@example.test', 'capabilities' => ['support']])->assertRedirect();
        $this->assertNotEmpty($this->mails('support1@example.test'));

        // Profile review and support reply.
        $lawyer = $this->approvedLawyer();
        $profile = DB::table('lawyer_profiles')->insertGetId(['user_id' => $lawyer->id, 'draft' => json_encode(['display_name' => 'Adv. P', 'city' => 'Agra', 'district' => 'Agra',
            'languages' => ['Hindi'], 'legal_areas' => ['Civil'], 'courts' => ['District'], 'qualifications' => 'LLB', 'experience_years' => 3, 'consultation_modes' => ['online'],
            'consultation_fee_minor' => 100, 'practice_summary' => null, 'public_phone' => null, 'office_address' => null]), 'status' => 'pending_review', 'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->post(self::ADMIN."/profiles/$profile/decision", ['decision' => 'published', 'reason' => 'Fields checked', 'revision' => '1'])->assertRedirect();
        $this->alerted($lawyer, 'profile.review.');

        $this->actingAs($client)->post('/support', ['category' => 'files', 'subject' => 'SECRET subject', 'body' => 'SECRET body'])->assertRedirect();
        $ticket = DB::table('support_tickets')->value('id');
        $this->actingAs($admin)->post(self::ADMIN."/support/$ticket", ['status' => 'in_progress', 'assigned_to' => $admin->id, 'body' => 'SECRET answer'])->assertRedirect();
        $this->alerted($client, "support.update.$ticket.");
        $this->actingAs($client)->post("/support/$ticket", ['body' => 'SECRET follow up'])->assertRedirect();
        $this->alerted($admin, "support.reply.$ticket.", false);
    }

    public function test_practice_work_alerts(): void
    {
        Storage::fake('local');
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner, 5);
        $client = $this->account('client');
        $record = $this->clientRecord($practice);
        $case = $this->caseFor($practice, $record, [$owner]);
        $junior = $this->member($practice, 'junior_lawyer');
        $base = "/practices/$practice/cases/$case";

        $this->actingAs($owner)->post("/practices/$practice/team/invitations", ['email' => 'invitee@example.test', 'role' => 'clerk'])->assertRedirect();
        $this->assertNotEmpty($this->mails('invitee@example.test'));

        $this->actingAs($owner)->post("/practices/$practice/clients/$record/link", ['client_id' => $client->public_id, 'confirm_recipient' => '1'])->assertRedirect();
        $this->alerted($client, "client.link.$record");
        $this->actingAs($client)->post("/client-links/$record/confirm")->assertRedirect();

        $this->actingAs($owner)->post("$base/updates", ['title' => 'SECRET title', 'body' => 'SECRET body', 'confirm_recipient' => '1'])->assertRedirect();
        $this->alerted($client, 'case.update.');

        $this->actingAs($owner)->post("$base/files", ['file' => UploadedFile::fake()->createWithContent('SECRET.pdf', "%PDF-1.4\n%%EOF")])->assertRedirect();
        DB::table('stored_files')->update(['scan_status' => 'clean']);
        $file = DB::table('stored_files')->value('id');
        $this->actingAs($owner)->post("$base/files/$file/share", ['confirm_recipient' => '1'])->assertRedirect();
        $this->alerted($client, 'file.shared.');

        $this->actingAs($owner)->post("$base/assignments", ['user_id' => $junior->id, 'active' => 1])->assertRedirect();
        $this->alerted($junior, "case.assigned.$case.");
        $this->actingAs($owner)->post("$base/tasks", ['title' => 'SECRET task', 'assigned_to' => $junior->id, 'priority' => 'normal', 'deadline' => now()->addWeek()->format('Y-m-d\TH:i')])->assertRedirect();
        $this->alerted($junior, 'task.assigned.');

        $when = now()->addDays(3)->format('Y-m-d\TH:i');
        $this->actingAs($owner)->post("$base/events", ['title' => 'SECRET hearing', 'type' => 'hearing', 'starts_at' => $when])->assertRedirect();
        $event = DB::table('calendar_events')->value('id');
        $this->alerted($junior, "event.$event.1");
        $this->actingAs($owner)->post("$base/events/$event", ['title' => 'SECRET hearing', 'starts_at' => now()->addDays(4)->format('Y-m-d\TH:i'), 'revision' => 1])->assertRedirect();
        $this->alerted($junior, "event.$event.2");

        // Reminder, then cancellation.
        $this->travel(3)->days();
        $this->travel(1)->hours();
        $this->artisan('platform:send-reminders')->assertSuccessful();
        $this->alerted($junior, 'reminder.');
        $this->actingAs($owner)->post("$base/events/$event/cancel", ['revision' => 2])->assertRedirect();
        $this->alerted($junior, "event.$event.3");

        // Chat: in-app and push only, by design.
        $this->actingAs($client)->post("/messages/start/$record")->assertRedirect();
        $conversation = DB::table('conversations')->value('id');
        $before = count($this->mails());
        $this->actingAs($client)->postJson("/messages/$conversation", ['body' => 'SECRET chat', 'client_message_id' => (string) Str::uuid()])->assertOk();
        // Everyone else in the chat is alerted, and a reply in the same hour alerts the other side too.
        $this->alerted($junior, "message.$conversation.", false);
        $this->alerted($owner, "message.$conversation.", false);
        $this->actingAs($junior)->postJson("/messages/$conversation", ['body' => 'SECRET reply', 'client_message_id' => (string) Str::uuid()])->assertOk();
        $this->alerted($client, "message.$conversation.", false);
        $this->assertCount($before, $this->mails());

        // One change reaches every assigned member, not only the first.
        $second = $this->member($practice, 'senior_lawyer');
        $this->actingAs($owner)->post("$base/assignments", ['user_id' => $second->id, 'active' => 1])->assertRedirect();
        $this->actingAs($owner)->post("$base/events", ['title' => 'Meeting', 'type' => 'meeting', 'starts_at' => now()->addWeek()->format('Y-m-d\TH:i')])->assertRedirect();
        $meeting = DB::table('calendar_events')->max('id');
        $this->alerted($junior, "event.$meeting.1");
        $this->alerted($second, "event.$meeting.1");
    }

    public function test_payment_booking_refund_and_payout_alerts(): void
    {
        $admin = $this->account('admin');
        $lawyer = $this->approvedLawyer();
        DB::table('lawyer_profiles')->insert(['user_id' => $lawyer->id, 'draft' => '[]', 'published' => '[]', 'visible' => true, 'status' => 'published', 'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $client = $this->account('client');

        $booked = function (string $account = '123456789012') use ($lawyer, $client) {
            $slot = DB::table('availability_slots')->insertGetId(['user_id' => $lawyer->id, 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'mode' => 'online', 'fee_minor' => 50000, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            $ref = basename((string) $this->actingAs($client)->post("/slots/$slot/book")->assertRedirect()->headers->get('Location'));
            $this->actingAs($client)->post("/payments/$ref/simulate", ['outcome' => 'success'])->assertRedirect();
            $order = DB::table('payment_orders')->where('provider_ref', $ref)->first();

            return [$order, DB::table('bookings')->where('id', $order->subject_id)->first()];
        };
        $complete = function (object $booking) use ($lawyer, $client) {
            DB::table('bookings')->where('id', $booking->id)->update(['starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2)]);
            $this->actingAs($client)->post("/bookings/{$booking->id}/respond", ['response' => 'completed'])->assertRedirect();
            $this->actingAs($lawyer)->post("/bookings/{$booking->id}/respond", ['response' => 'completed'])->assertRedirect();
        };

        // Paid and confirmed, completed, released.
        [$order, $booking] = $booked();
        $this->alerted($client, "payment.paid.{$order->id}");
        $this->alerted($client, "booking.confirmed.{$booking->id}");
        $this->alerted($lawyer, "booking.new.{$booking->id}");
        $complete($booking);
        $this->alerted($lawyer, "booking.released.{$booking->id}");

        // Withdrawal: paid, then failed (simulator picks the outcome from the account number).
        foreach (['123456789012' => 'paid', '123456780000' => 'failed'] as $account => $status) {
            $this->actingAs($lawyer)->post('/earnings/beneficiary', ['holder_name' => 'A Lawyer', 'account_number' => (string) $account, 'ifsc' => 'ICIC0000001'])->assertRedirect();
            $this->actingAs($lawyer)->post('/earnings/withdraw', ['amount' => '100', 'token' => (string) Str::uuid()])->assertRedirect();
            $payout = DB::table('payouts')->orderByDesc('id')->first();
            $this->assertSame($status, $payout->status);
            $this->alerted($lawyer, "payout.{$payout->id}.$status");
        }

        // Cancelled by the Client, then refunded by an administrator.
        [$order, $booking] = $booked();
        $this->actingAs($client)->post("/bookings/{$booking->id}/cancel", ['reason' => 'SECRET cancel reason'])->assertRedirect();
        $this->alerted($lawyer, "booking.cancelled.{$booking->id}");
        $refund = DB::table('refunds')->where('payment_order_id', $order->id)->value('id');
        $this->actingAs($admin)->post(self::ADMIN."/refunds/$refund/approve")->assertRedirect();
        $this->actingAs($admin)->post(self::ADMIN."/refunds/$refund/process")->assertRedirect();
        $this->alerted($client, "refund.done.{$booking->id}");
        $this->alerted($lawyer, "refund.lawyer.{$booking->id}");

        // A payment that arrives after the slot was resold needs review, then is refunded.
        $slot = DB::table('availability_slots')->insertGetId(['user_id' => $lawyer->id, 'starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(5)->addHour(), 'mode' => 'online', 'fee_minor' => 50000, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $ref = basename((string) $this->actingAs($client)->post("/slots/$slot/book")->headers->get('Location'));
        $late = DB::table('payment_orders')->where('provider_ref', $ref)->first();
        DB::table('bookings')->where('id', $late->subject_id)->update(['reservation_expires_at' => now()->subMinute()]);
        $this->artisan('platform:expire-reservations')->assertSuccessful();
        $second = $this->account('client');
        $ref2 = basename((string) $this->actingAs($second)->post("/slots/$slot/book")->headers->get('Location'));
        $this->actingAs($second)->post("/payments/$ref2/simulate", ['outcome' => 'success']);
        $this->actingAs($client)->post("/payments/$ref/simulate", ['outcome' => 'success'])->assertRedirect();
        $this->alerted($client, "payment.exception.{$late->id}");
        $this->actingAs($admin)->post(self::ADMIN."/transactions/{$late->id}/refund", ['reason' => 'Slot was sold to someone else'])->assertRedirect();
        $refund = DB::table('refunds')->where('payment_order_id', $late->id)->value('id');
        $held = Settlement::balances($lawyer->id)['held'];
        $this->actingAs($admin)->post(self::ADMIN."/refunds/$refund/approve")->assertRedirect();
        $this->actingAs($admin)->post(self::ADMIN."/refunds/$refund/process")->assertRedirect();
        $this->alerted($client, "refund.done.o{$late->id}");
        // Nothing was ever credited for the late payment, and the second Client keeps the slot.
        $this->assertSame($held, Settlement::balances($lawyer->id)['held']);
        $this->assertSame('booked', DB::table('availability_slots')->where('id', $slot)->value('status'));
    }
}
