<?php

namespace HighEpsilon\Platform\Support;

use Illuminate\Support\Facades\DB;

/**
 * The lawyer's road from registration to appearing in Find a lawyer. The portal and the app both show
 * what this returns, so the two never disagree about where someone is or what to do next.
 */
final class LawyerOnboarding
{
    public static function for(object $user): array
    {
        $application = DB::table('lawyer_applications')->where('user_id', $user->id)->first();
        $profile = DB::table('lawyer_profiles')->where('user_id', $user->id)->first();
        $latest = $application ? DB::table('credential_files')->where('lawyer_application_id', $application->id)->max('revision') : null;
        $scans = $latest === null ? collect() : DB::table('credential_files')->where(['lawyer_application_id' => $application->id, 'revision' => $latest])->pluck('scan_status');

        $verified = (bool) $user->email_verified_at;
        $status = $application->status ?? null;
        $approved = $status === 'approved';
        $asked = $status === 'more_information';
        $published = (bool) ($profile->published ?? false);
        $pending = ($profile->status ?? null) === 'pending_review';
        $changes = ($profile->status ?? null) === 'changes_requested';
        $filesOk = $approved || ($scans->isNotEmpty() && $scans->every(fn ($s) => $s === 'clean'));
        $scanning = $scans->contains('pending_scan');
        $filesBad = ! $filesOk && $scans->isNotEmpty() && ! $scanning;

        $steps = [
            self::step('email', 'Verify your email', 'you', $verified,
                'Open the link we emailed to '.$user->email.'.'),
            self::step('details', 'Submit professional details', 'you', $application && ! $asked,
                $asked ? 'Admin asked for more information: "'.$application->review_reason.'". Upload any new document first, then check your details and press Resubmit.'
                    : 'Enter your Bar Council, enrolment number, practice name and city, then submit.',
                ['Enter details', '/dashboard#professional-details', 'Credentials'], $asked ? 'attention' : null),
            self::step('credential', 'Upload supporting credentials', 'you', $filesOk,
                $scanning ? 'Your file is being safety-checked. Refresh in a minute.'
                    : ($filesBad ? 'Your file did not pass the safety check. Upload it again as a PDF, JPG or PNG.'
                        : 'Upload your enrolment certificate or Bar Council ID as a PDF, JPG or PNG. Only you and Admin can see it.'),
                $scanning ? null : ['Upload file', '/dashboard#credentials', 'Credentials'], $scanning ? 'waiting' : ($filesBad ? 'attention' : null)),
            self::step('approval', 'Admin checks your credentials', 'admin', $approved,
                $status === 'rejected' ? 'Your application was not approved: "'.$application->review_reason.'". Contact support if you think this is a mistake.'
                    : 'Admin is reviewing your application. Nothing to do now; we notify you when it is decided. You can prepare your public profile while you wait.',
                $status === 'rejected' ? ['Contact support', '/support', 'Support'] : ($profile ? null : ['Prepare profile', '/profile', 'Profile']),
                $status === 'rejected' ? 'attention' : 'waiting'),
            self::step('profile', 'Fill and save your public profile', 'you', $published || ($profile && ! $changes),
                $changes ? 'Admin asked for changes: "'.$profile->review_reason.'". Edit your profile and save it again.'
                    : 'Fill the required fields, choose at least one consultation mode, set your fee, then press Save private draft.',
                ['Open profile', '/profile', 'Profile'], $changes ? 'attention' : null),
            self::step('submit', 'Submit your profile for review', 'you', $published || $pending,
                'On the profile page, tick the consent box and press Submit for review.',
                ['Submit for review', '/profile#submit', 'Profile']),
            self::step('publish', 'Admin publishes your profile', 'admin', $published,
                'Admin is reviewing your profile. Nothing to do now; we notify you when it is decided.', null, 'waiting'),
        ];

        // Only the first unfinished step is "now"; later ones stay greyed out with no instructions.
        $current = null;
        foreach ($steps as $i => &$step) {
            if ($step['state'] === 'done') {
                continue;
            }
            if ($current === null) {
                $current = $i;

                continue;
            }
            $step = [...$step, 'state' => 'todo', 'hint' => null, 'action' => null];
        }
        unset($step);

        $active = $user->account_status === 'active';
        $visible = $published && $approved && $active && (bool) $profile->visible;
        $slots = DB::table('availability_slots')->where(['user_id' => $user->id, 'status' => 'open'])->where('starts_at', '>', now())->exists();

        [$headline, $hint, $action] = match (true) {
            $visible => ['Clients can find you', $slots ? 'Your profile is in Find a lawyer and clients can book your open slots.'
                : 'Your profile is in Find a lawyer. Add a time slot so clients can book you.',
                $slots ? null : ['label' => 'Add time slots', 'web' => '/availability', 'app' => 'Availability']],
            $verified && ! $active => ['Your account is not active', 'Clients cannot see your profile. Contact support.',
                ['label' => 'Contact support', 'web' => '/support', 'app' => 'Support']],
            $published && $approved => ['Your profile is hidden', 'Open your profile and press Show in directory so clients can find you.',
                ['label' => 'Open profile', 'web' => '/profile', 'app' => 'Profile']],
            $current !== null && $steps[$current]['state'] === 'waiting' => ['Waiting: '.$steps[$current]['title'], $steps[$current]['hint'], $steps[$current]['action']],
            $current !== null => ['Your next step: '.$steps[$current]['title'], $steps[$current]['hint'], $steps[$current]['action']],
            default => ['Clients cannot see your profile yet', 'Contact support.', ['label' => 'Contact support', 'web' => '/support', 'app' => 'Support']],
        };

        return ['visible' => $visible, 'done' => count(array_filter($steps, fn ($s) => $s['state'] === 'done')), 'total' => count($steps),
            'headline' => $headline, 'hint' => $hint, 'action' => $action, 'steps' => $steps];
    }

    private static function step(string $key, string $title, string $by, mixed $done, string $hint, ?array $action = null, ?string $open = null): array
    {
        return ['key' => $key, 'title' => $title, 'by' => $by, 'state' => $done ? 'done' : ($open ?? 'current'),
            'hint' => $done ? null : $hint, 'action' => $done || ! $action ? null : ['label' => $action[0], 'web' => $action[1], 'app' => $action[2]]];
    }
}
