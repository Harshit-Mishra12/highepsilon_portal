<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Reminder plans are bound to an event revision: rescheduling or cancelling supersedes every pending reminder first. */
final class Reminders
{
    public static function plan(int $eventId): void
    {
        $event = DB::table('calendar_events')->find($eventId);
        $desired = [];
        if ($event && ! $event->cancelled_at) {
            $users = DB::table('case_assignments')->where(['legal_case_id' => $event->legal_case_id, 'active' => true])->pluck('user_id');
            foreach ($users as $user) {
                foreach (config('workspace.reminder_minutes') as $minutes) {
                    $at = Carbon::parse($event->starts_at)->subMinutes($minutes);
                    if ($at->isFuture()) {
                        $desired[$user.'|'.$at->format('Y-m-d H:i:s')] = ['user_id' => $user, 'remind_at' => $at];
                    }
                }
            }
        }
        $existing = DB::table('scheduled_reminders')->where('calendar_event_id', $eventId)->get();
        foreach ($existing as $row) {
            $key = $row->user_id.'|'.Carbon::parse($row->remind_at)->format('Y-m-d H:i:s');
            $wanted = $event && $row->event_revision === $event->revision && isset($desired[$key]);
            if ($row->status === 'pending' && ! $wanted) {
                DB::table('scheduled_reminders')->where('id', $row->id)->update(['status' => 'superseded', 'updated_at' => now()]);
            } elseif ($row->status === 'superseded' && $wanted) {
                DB::table('scheduled_reminders')->where('id', $row->id)->update(['status' => 'pending', 'updated_at' => now()]);
            }
            if ($wanted) {
                unset($desired[$key]); // already represented (pending, re-activated or already sent: never re-sent)
            }
        }
        foreach ($desired as $row) {
            DB::table('scheduled_reminders')->insert(['calendar_event_id' => $eventId, 'user_id' => $row['user_id'], 'event_revision' => $event->revision,
                'remind_at' => $row['remind_at'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Sends due reminders once. Superseded/cancelled/unassigned cases are skipped, never re-sent. */
    public static function dispatchDue(): int
    {
        $sent = 0;
        $due = DB::table('scheduled_reminders')->where('status', 'pending')->where('remind_at', '<=', now())->orderBy('id')->limit(500)->get();
        foreach ($due as $reminder) {
            $claimed = DB::table('scheduled_reminders')->where(['id' => $reminder->id, 'status' => 'pending'])->update(['status' => 'processing', 'updated_at' => now()]);
            if (! $claimed) {
                continue;
            }
            $event = DB::table('calendar_events')->join('legal_cases', 'legal_cases.id', '=', 'calendar_events.legal_case_id')
                ->where('calendar_events.id', $reminder->calendar_event_id)->select('calendar_events.*', 'legal_cases.practice_id')->first();
            $valid = $event && ! $event->cancelled_at && $event->revision === $reminder->event_revision
                && DB::table('case_assignments')->where(['legal_case_id' => $event->legal_case_id, 'user_id' => $reminder->user_id, 'active' => true])->exists()
                && self::stillMember($reminder->user_id, $event->practice_id);
            if ($valid) {
                Notices::send($reminder->user_id, 'reminder.'.$reminder->id, 'Reminder: you have an upcoming '.$event->type.'.', '/practices/'.$event->practice_id.'/cases/'.$event->legal_case_id);
                $sent++;
            }
            DB::table('scheduled_reminders')->where('id', $reminder->id)->update(['status' => $valid ? 'sent' : 'superseded', 'updated_at' => now()]);
        }

        return $sent;
    }

    private static function stillMember(int $user, int $practice): bool
    {
        try {
            PracticeAccess::membership(User::findOrFail($user), $practice);

            return true;
        } catch (HttpException) {
            return false;
        }
    }
}
