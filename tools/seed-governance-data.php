<?php
/**
 * LOCAL DEVELOPMENT ONLY. Fills the Admin "governance and safety" pages with realistic records so every state is visible:
 * Deletion requests (requested / verified / completed / rejected), Support (all statuses, assigned and unassigned, all categories),
 * Audit (a month of events from admins, staff, lawyers and clients), Settings (help text, official links, policy text),
 * Staff (support executives with different capabilities, one suspended) and System health (failed jobs, dictation reports).
 *
 * Usage (from portal/admin):  php ../../tools/seed-governance-data.php      Safe to run again. Refuses outside APP_ENV=local.
 * Nothing here fakes a health signal: scheduler, mail and scanner checks still report the real state of this machine.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

chdir(__DIR__.'/../portal/admin');
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('local')) {
    fwrite(STDERR, "Refused: APP_ENV must be local.\n");
    exit(1);
}
mt_srand(20261209);
$now = now();
$admin = DB::table('users')->where('account_type', 'admin')->orderBy('id')->first();
$uid = fn (string $email) => DB::table('users')->where('email', $email)->value('id');

// ------------------------------------------------------------------------------------------------ settings
$settings = [
    'official_ecourts_url' => 'https://ecourts.gov.in/ecourts_home/',
    'official_efiling_url' => 'https://filing.ecourts.gov.in/pdedev/',
    'help_text' => 'Need a hand? Open Support from the menu and describe the problem; do not include passwords or one-time codes. Lawyer verification usually takes two to three working days. Consultation fees are held by the platform until both sides confirm the session.',
    'privacy_policy_url' => 'https://www.highepsilon.example/privacy',
    'terms_url' => 'https://www.highepsilon.example/terms',
    'refund_policy_url' => 'https://www.highepsilon.example/refunds',
    'deletion_policy_text' => 'Verified deletion requests are reviewed within 7 working days. The account is closed and signed out of every device straight away. Records the platform must keep for payment, tax or legal reasons are retained for the period the law requires and then removed. (Wording is a working draft awaiting the owner\'s approved retention policy.)',
    'support_contact' => 'Support desk: support@highepsilon.example · Monday to Saturday, 10:00 to 18:00 IST',
];
foreach ($settings as $key => $value) {
    DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_by' => $admin->id, 'updated_at' => $now->copy()->subDays(rand(2, 9)), 'created_at' => $now->copy()->subDays(10)]);
}

// ------------------------------------------------------------------------------------------------ staff
$staffDefs = [
    'neha.srivastava@omepsilon.example.test' => ['Neha Srivastava', ['support', 'manage_accounts'], 'active', 30],
    'karan.malhotra@omepsilon.example.test' => ['Karan Malhotra', ['support', 'review_lawyers', 'manage_templates'], 'active', 24],
    'divya.pathak@omepsilon.example.test' => ['Divya Pathak', ['manage_refunds', 'manage_plans', 'view_audit'], 'active', 18],
    'vivek.anand@omepsilon.example.test' => ['Vivek Anand', ['support'], 'suspended', 40],
];
$staff = [];
foreach ($staffDefs as $email => [$name, $caps, $status, $ago]) {
    $id = DB::table('users')->where('email', $email)->value('id');
    $values = ['name' => $name, 'account_type' => 'admin', 'admin_role' => 'support_executive', 'admin_capabilities' => json_encode($caps), 'account_status' => $status, 'email_verified_at' => $now->copy()->subDays($ago), 'updated_at' => $now];
    if ($id) {
        DB::table('users')->where('id', $id)->update($values);
    } else {
        $id = DB::table('users')->insertGetId($values + ['email' => $email, 'password' => Hash::make(Str::random(40)), 'created_at' => $now->copy()->subDays($ago + 1)]);
    }
    $staff[$name] = $id;
}
[$neha, $karan, $divya, $vivek] = array_values($staff);

// extra people for requests that are in a closed state
$mk = function (string $name, string $email, string $type, string $status) use ($now) {
    $id = DB::table('users')->where('email', $email)->value('id');
    if (! $id) {
        $id = DB::table('users')->insertGetId(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(40)), 'account_type' => $type, 'account_status' => $status, 'email_verified_at' => $now->copy()->subDays(60),
            'public_id' => ($type === 'lawyer' ? 'LAW-' : 'CLI-').Str::ulid(), 'created_at' => $now->copy()->subDays(70), 'updated_at' => $now]);
    }

    return $id;
};
$harpreet = $mk('Harpreet Bedi', 'harpreet.bedi@mail.example.test', 'client', 'closed');
$namrata = $mk('Adv. Namrata Pillai', 'namrata.pillai@advocates.example.test', 'lawyer', 'closed');
$vinod = $mk('Vinod Rastogi', 'vinod.rastogi@mail.example.test', 'client', 'active');
$sonal = $mk('Sonal Kapoor', 'sonal.kapoor@mail.example.test', 'client', 'active');

// ------------------------------------------------------------------------------------------------ deletion requests
DB::table('deletion_requests')->delete();
$dr = function (int $user, string $channel, string $status, ?string $reason, int $ago, ?array $done = null) use ($now) {
    $v = ['user_id' => $user, 'channel' => $channel, 'status' => $status, 'reason' => $reason, 'created_at' => $now->copy()->subDays($ago), 'updated_at' => $now->copy()->subDays(max(0, $ago - 1)),
        'verified_at' => in_array($status, ['verified', 'completed', 'rejected'], true) ? $now->copy()->subDays($ago)->addMinutes(12) : null];
    if ($done) {
        $v += ['processed_by' => $done[0], 'resolution' => $done[1], 'processed_at' => $now->copy()->subDays($done[2])];
    }

    return DB::table('deletion_requests')->insertGetId($v);
};
// requested: public form, e-mail link not yet confirmed
$dr($uid('ankit.pathak@mail.example.test'), 'web_public', 'requested', null, 1);
$dr($uid('seema.kulshreshtha@mail.example.test'), 'web_public', 'requested', null, 3);
// verified: waiting for an administrator
$dr($uid('amit.tiwari@mail.example.test'), 'web_signed_in', 'verified', 'I no longer need the service and would like my personal data removed.', 2);
$dr($uid('sunita.devi@mail.example.test'), 'web_signed_in', 'verified', 'Moving abroad. Please close my account and delete my uploaded documents.', 4);
$dr($uid('pallavi.joshi@advocates.example.test'), 'web_signed_in', 'verified', 'I am retiring from practice and want my profile and account removed.', 5);
// completed
$id = $dr($harpreet, 'web_signed_in', 'completed', 'Duplicate account. I now use a different email address.', 21, [$neha, 'Identity confirmed by verified email link. Account closed and all sessions ended. Booking records and payment receipts are retained as required for accounting; personal profile details are hidden.', 19]);
DB::table('account_actions')->insert(['user_id' => $harpreet, 'actor_id' => $neha, 'previous_status' => 'active', 'status' => 'closed', 'reason' => "Deletion request $id: account closed at the holder's request.", 'created_at' => $now->copy()->subDays(19)]);
$id = $dr($namrata, 'web_signed_in', 'completed', 'I have relocated and no longer practise on the platform.', 34, [$admin->id, 'Verified request. Public profile hidden and open availability cancelled; no pending consultations or payouts. Account closed.', 32]);
DB::table('account_actions')->insert(['user_id' => $namrata, 'actor_id' => $admin->id, 'previous_status' => 'active', 'status' => 'closed', 'reason' => "Deletion request $id: lawyer retired from the platform; no open commitments.", 'created_at' => $now->copy()->subDays(32)]);
// rejected
$dr($vinod, 'web_signed_in', 'rejected', 'Close my account today.', 14, [$neha, 'Not completed: a consultation payment of this client is under dispute review. The request can be raised again once the dispute is decided.', 13]);
$dr($sonal, 'web_public', 'rejected', 'Please delete everything about me.', 27, [$admin->id, 'Not completed: the request could not be tied to this account holder because the confirmation link was opened from a different email address. Contact support to start again.', 26]);

// ------------------------------------------------------------------------------------------------ support
$ticket = function (string $email, string $cat, string $subject, string $status, int $ago, ?int $assignee, array $thread) use ($now, $uid) {
    $requester = $uid($email);
    if (! $requester || DB::table('support_tickets')->where(['requester_id' => $requester, 'subject' => $subject])->exists()) {
        return;
    }
    $id = DB::table('support_tickets')->insertGetId(['requester_id' => $requester, 'category' => $cat, 'subject' => $subject, 'status' => $status, 'assigned_to' => $assignee,
        'created_at' => $now->copy()->subDays($ago), 'updated_at' => $now->copy()->subDays(max(0, $ago - (int) floor(count($thread) / 2)))]);
    foreach ($thread as $i => [$who, $body]) {
        DB::table('support_replies')->insert(['support_ticket_id' => $id, 'author_id' => $who === 'u' ? $requester : $who, 'body' => $body, 'created_at' => $now->copy()->subDays($ago)->addHours(3 + $i * 7)]);
    }
};
$ticket('rajesh.kumar@mail.example.test', 'account', 'I did not receive the email to verify my account', 'open', 0, null, [['u', 'I registered an hour ago but no verification email has arrived. I have checked the spam folder as well.']]);
$ticket('meenakshi.rathore@mail.example.test', 'privacy', 'Who can see the documents I upload?', 'open', 1, null, [['u', 'Before I upload my property papers I would like to know who exactly can open them: only my lawyer, or the platform staff too?']]);
$ticket('rekha.nigam@advocates.example.test', 'practice', 'Seat limit reached when adding a junior lawyer', 'open', 2, null, [['u', 'My practice has a plan with five seats but the invitation to a new junior lawyer says no seat is available. Two seats show as reserved.']]);
$ticket('aditya.khurana@mail.example.test', 'files', 'Uploaded scan shows "pending safety check" for hours', 'open', 1, null, [['u', 'My signed agreement (PDF, 3 MB) has shown "pending safety check" since this morning. Is something wrong with it?']]);
$ticket('faisal.qureshi@advocates.example.test', 'verification', 'Update enrolment certificate after name correction', 'open', 3, null, [['u', 'My Bar Council issued a corrected certificate after a spelling fix in my name. How do I replace the earlier upload on my approved application?']]);
$ticket('anita.verma@advocates.example.test', 'documents', 'Page count differs between preview and downloaded PDF', 'in_progress', 4, $karan, [['u', 'The preview showed 6 pages but the PDF I exported has 7. I need the exact count for the stamp paper.'], [$karan, 'Thanks for reporting this. We have reproduced it with your draft and are checking the page-break handling. Please do not print yet.']]);
$ticket('zoya.hasan@mail.example.test', 'account', 'Cannot sign in after changing my password', 'in_progress', 3, $neha, [['u', 'I changed my password yesterday and now the app says my credentials are wrong on my phone but the website works.'], [$neha, 'Your mobile session was signed out when the password changed. Please sign in again with the new password. Tell us if the error continues and we will check the device list.'], ['u', 'Still failing on the phone. The website is fine.']]);
$ticket('tanvi.saxena@advocates.example.test', 'practice', 'Need an additional clerk account for the practice', 'in_progress', 5, $neha, [['u', 'Our office clerk needs access to cases and the calendar but not to billing. Can we invite more than one clerk?'], [$neha, 'Yes, clerks do not use a lawyer seat. Please invite them from Practice > Team and choose the clerk role. We are checking why your first invitation email bounced.']]);
$ticket('meera.iyer@advocates.example.test', 'privacy', 'Request to export audit history for my practice', 'in_progress', 6, $divya, [['u', 'For our annual compliance review I need a list of who downloaded client documents in the last quarter.'], [$divya, 'Audit exports are restricted to administrators. We are preparing a filtered extract for your practice and will attach the summary here.']]);
$ticket('sunita.devi@mail.example.test', 'documents', 'How do I get the final PDF of my guided application?', 'resolved', 9, $neha, [['u', 'I filled in the RTI application but cannot find where to download the final document.'], [$neha, 'Open the draft, choose Preview, then Finalise. The download appears once the page-based payment is confirmed. We have also resent the payment receipt.'], ['u', 'Got it, I could download it. Thank you.']]);
$ticket('rohit.sharma@advocates.example.test', 'verification', 'Application was marked "more information"; what is missing?', 'resolved', 14, $karan, [['u', 'My application shows "more information" but I cannot see what is needed.'], [$karan, 'The reviewer asked for a complete copy of the enrolment certificate; the first upload was cut off at the edge. Please upload the full page.'], ['u', 'Re-uploaded the full certificate.'], [$karan, 'Received and verified. The application is approved.']]);
$ticket('priyanka.chaturvedi@mail.example.test', 'other', 'Suggestion: show lawyer languages on the search results', 'resolved', 18, $neha, [['u', 'It would help to see the languages a lawyer speaks directly in the search list instead of opening each profile.'], [$neha, 'Thank you for the suggestion. Languages are shown on each profile card in the directory filter; we have passed your note to the product team.']]);
$ticket('kiran.bajpai@mail.example.test', 'account', 'Please change the mobile number on my account', 'closed', 26, $neha, [['u', 'My old number is switched off. How do I update the mobile number on my profile?'], [$neha, 'You can update it under Account > Contact details. Closing this ticket as the update is self-service. Reopen if you face problems.']]);
$ticket('mohit.bansal@mail.example.test', 'files', 'Shared file is no longer visible to my lawyer', 'closed', 31, $vivek, [['u', 'My lawyer says the property document I shared yesterday is not visible to her.'], [$vivek, 'The share had been revoked when the file was replaced. A new share has been created for your lawyer. Closing this ticket.']]);
// assign a few of the earlier tickets to staff so the "mine" and assigned views have data
DB::table('support_tickets')->where('id', 3)->update(['assigned_to' => $karan, 'status' => 'in_progress']);

// ------------------------------------------------------------------------------------------------ audit trail (appended; existing rows kept)
$cities = ['49.36.', '106.208.', '117.201.', '152.58.', '103.211.', '27.59.', '223.185.'];
$ip = fn () => $cities[array_rand($cities)].rand(1, 254).'.'.rand(2, 253);
$people = [
    ['admin', $admin->id, 'super_admin'], ['neha', $neha, 'support_executive'], ['karan', $karan, 'support_executive'], ['divya', $divya, 'support_executive'],
];
$actors = ['lawyer' => [$uid('anita.verma@advocates.example.test'), $uid('rohit.sharma@advocates.example.test'), $uid('meera.iyer@advocates.example.test'), $uid('tanvi.saxena@advocates.example.test'), $uid('rekha.nigam@advocates.example.test')],
    'client' => [$uid('rajesh.kumar@mail.example.test'), $uid('sunita.devi@mail.example.test'), $uid('neha.agarwal@mail.example.test'), $uid('suresh.nayak@mail.example.test'), $uid('zoya.hasan@mail.example.test')]];
$events = [];
$push = function (?int $actor, ?string $role, string $action, string $type, $id, int $minutesAgo, ?int $practice = null) use (&$events, $now, $ip) {
    $events[] = ['actor_id' => $actor, 'actor_role' => $role, 'practice_id' => $practice, 'action' => $action, 'subject_type' => $type, 'subject_id' => (string) $id, 'ip_address' => $ip(), 'created_at' => $now->copy()->subMinutes($minutesAgo)];
};
$day = 1440;
if (DB::table('audit_events')->where('action', 'settings.updated')->where('actor_id', $admin->id)->doesntExist()) {
    // administrator and staff activity over the last 30 days
    foreach (range(1, 28) as $i) {
        $push($admin->id, 'super_admin', 'account.signed_in', 'user', $admin->id, $i * $day - rand(0, 600));
    }
    $push($admin->id, 'super_admin', 'settings.updated', 'platform_settings', 'all', 8 * $day);
    $push($admin->id, 'super_admin', 'settings.updated', 'platform_settings', 'all', 3 * $day + 200);
    foreach ([[$neha, 30], [$karan, 24], [$divya, 18], [$vivek, 40]] as [$sid, $ago]) {
        $push($admin->id, 'super_admin', 'admin.staff_created', 'user', $sid, $ago * $day);
    }
    $push($admin->id, 'super_admin', 'admin.staff_updated', 'user', $vivek, 12 * $day);
    foreach ([$neha, $karan, $divya] as $s) {
        foreach (range(1, 6) as $k) {
            $push($s, 'support_executive', 'account.signed_in', 'user', $s, $k * 2 * $day - rand(0, 500));
        }
    }
    foreach (range(1, 14) as $t) {
        $s = [$neha, $karan][$t % 2];
        $push($s, 'support_executive', 'support.ticket_viewed', 'support_ticket', ($t % 11) + 1, $t * 45 + rand(0, 40));
        $push($s, 'support_executive', 'support.ticket_updated', 'support_ticket', ($t % 11) + 1, $t * 45 - 10 + rand(0, 20));
    }
    foreach (DB::table('lawyer_applications')->pluck('id') as $aid) {
        $push($karan, 'support_executive', 'credential.download_authorized', 'credential_file', $aid, rand(2, 20) * $day);
    }
    $push($karan, 'support_executive', 'lawyer.approved', 'lawyer_application', 8, 9 * $day);
    $push($karan, 'support_executive', 'lawyer.rejected', 'lawyer_application', 6, 12 * $day);
    $push($karan, 'support_executive', 'lawyer.more_information_requested', 'lawyer_application', 4, 10 * $day);
    $push($neha, 'support_executive', 'account.suspended', 'account_action', 2, 11 * $day);
    $push($neha, 'support_executive', 'account.deletion_completed', 'deletion_request', 1, 19 * $day);
    $push($admin->id, 'super_admin', 'account.deletion_completed', 'deletion_request', 2, 32 * $day);
    $push($neha, 'support_executive', 'account.deletion_rejected', 'deletion_request', 3, 13 * $day);
    $push($admin->id, 'super_admin', 'account.deletion_rejected', 'deletion_request', 4, 26 * $day);
    $push($divya, 'support_executive', 'plan.renewed', 'practice', 3, 6 * $day);
    $push($divya, 'support_executive', 'plan.upgraded', 'practice', 4, 15 * $day, 4);
    $push($divya, 'support_executive', 'refund.approved', 'refund', 1, 5 * $day);
    $push($divya, 'support_executive', 'payout.released', 'payout', 1, 4 * $day);
    $push($divya, 'support_executive', 'audit.exported', 'audit_event', 'csv', 2 * $day);
    $push($divya, 'support_executive', 'rate.version_created', 'category_rate', 1, 20 * $day);
    // lawyer and client activity
    foreach ($actors['lawyer'] as $k => $l) {
        foreach (range(1, 5) as $j) {
            $push($l, 'lawyer', 'account.signed_in', 'user', $l, $j * 3 * $day + $k * 90 - rand(0, 300));
        }
        $push($l, 'lawyer', 'document.exported', 'draft_output', $k + 1, ($k + 1) * 2 * $day);
        $push($l, 'lawyer', 'document.downloaded', 'draft_output', $k + 1, ($k + 1) * 2 * $day - 25);
        $push($l, 'lawyer', 'file.uploaded', 'stored_file', $k + 10, ($k + 2) * $day);
        $push($l, 'lawyer', 'case.created', 'legal_case', $k + 1, ($k + 3) * $day);
        $push($l, 'lawyer', 'draft.created', 'draft', $k + 1, ($k + 3) * $day - 40);
        $push($l, 'lawyer', 'signature.placement_confirmed', 'signature_application', $k + 1, ($k + 1) * $day);
    }
    foreach ($actors['client'] as $k => $c) {
        foreach (range(1, 4) as $j) {
            $push($c, 'client', 'account.signed_in', 'user', $c, $j * 4 * $day + $k * 70 - rand(0, 300));
        }
        $push($c, 'client', 'booking.reserved', 'booking', $k + 1, ($k + 2) * $day);
        $push($c, 'client', 'payment.verified', 'payment_order', $k + 1, ($k + 2) * $day - 6);
        $push($c, 'client', 'file.uploaded', 'stored_file', $k + 20, ($k + 4) * $day);
        $push($c, 'client', 'document.downloaded', 'draft_output', $k + 5, ($k + 3) * $day);
    }
    // unauthenticated / security-relevant events
    foreach (range(1, 6) as $k) {
        $push(null, null, 'account.signin_failed', 'user', $uid('admin@om-epsilon.test'), $k * 80 + 30);
    }
    $push($uid('farah.siddiqui@mail.example.test'), 'client', 'account.password_reset', 'user', $uid('farah.siddiqui@mail.example.test'), 16 * $day);
    foreach (array_chunk($events, 100) as $chunk) {
        DB::table('audit_events')->insert($chunk);
    }
    echo count($events)." audit events added\n";
}

// ------------------------------------------------------------------------------------------------ system health inputs
if (DB::table('failed_jobs')->count() === 0) {
    foreach ([['HighEpsilon\\Platform\\Jobs\\ScanStoredFile', 'default', 3, 'The malware scanner did not answer within 80 seconds.'], ['HighEpsilon\\Platform\\Jobs\\ScanCredential', 'default', 4, 'The malware scanner did not answer within 80 seconds.'],
        ['Illuminate\\Notifications\\SendQueuedNotification', 'default', 6, 'Connection to the mail server timed out.'], ['HighEpsilon\\Platform\\Jobs\\ScanStoredFile', 'default', 9, 'Stored file no longer exists on the private disk.']] as [$job, $queue, $ago, $why]) {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => $queue, 'payload' => json_encode(['displayName' => $job, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'attempts' => 3]),
            'exception' => $why, 'failed_at' => $now->copy()->subDays($ago)]);
    }
}
if (DB::table('dictation_reports')->count() === 0) {
    $weights = ['inserted' => 46, 'started' => 20, 'no_speech' => 9, 'permission_denied' => 6, 'unsupported' => 5, 'network' => 4, 'service_denied' => 2, 'language_unsupported' => 3, 'no_microphone' => 3, 'other' => 2];
    $pool = [];
    foreach ($weights as $k => $w) {
        $pool = array_merge($pool, array_fill(0, $w, $k));
    }
    $combos = [['Chrome', 'Windows'], ['Chrome', 'Android'], ['Edge', 'Windows'], ['Safari', 'iOS'], ['Safari', 'macOS'], ['Firefox', 'Windows'], ['Chrome', 'macOS']];
    $rows = [];
    foreach (range(1, 120) as $i) {
        [$browser, $platform] = $combos[array_rand($combos)];
        $unsupported = $browser === 'Firefox' && rand(0, 1);
        $rows[] = ['outcome' => $unsupported ? 'unsupported' : $pool[array_rand($pool)], 'language' => rand(0, 99) < 55 ? 'hi-IN' : 'en-IN', 'mode' => rand(0, 99) < 30 ? 'hinglish' : 'normal',
            'browser' => $browser, 'platform' => $platform, 'created_at' => $now->copy()->subDays(rand(0, 27))->subMinutes(rand(0, 1400))];
    }
    DB::table('dictation_reports')->insert($rows);
}

echo "Governance data ready: ".DB::table('support_tickets')->count().' tickets, '.DB::table('deletion_requests')->count().' deletion requests, '.DB::table('audit_events')->count()." audit events.\n";
