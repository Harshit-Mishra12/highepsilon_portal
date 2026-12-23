<?php

namespace HighEpsilon\Platform\Http\Controllers;

use HighEpsilon\Platform\Payments\Payments;
use HighEpsilon\Platform\Support\Audit;
use HighEpsilon\Platform\Support\LawyerOnboarding;
use HighEpsilon\Platform\Support\Money;
use HighEpsilon\Platform\Support\Notices;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** LW-01 profile/availability and the public directory counterpart (CL-02 subset). */
class ProfileController extends Controller
{
    public const MODES = ['online' => 'Online (in-app call once enabled)', 'in_person' => 'In person', 'phone' => 'Phone'];

    private function lawyer(Request $request): void
    {
        abort_unless($request->user()->account_type === 'lawyer', 403);
    }

    private function approved(int $user): bool
    {
        return DB::table('lawyer_applications')->where(['user_id' => $user, 'status' => 'approved'])->exists();
    }

    public function edit(Request $request)
    {
        $this->lawyer($request);
        $profile = DB::table('lawyer_profiles')->where('user_id', $request->user()->id)->first();
        $draft = $profile ? json_decode($profile->draft, true) : [];
        $published = $profile?->published ? json_decode($profile->published, true) : null;
        $approved = $this->approved($request->user()->id);

        return view('platform::profile', ['profile' => $profile, 'draft' => $draft, 'published' => $published, 'approved' => $approved, 'modes' => self::MODES,
            'onboarding' => LawyerOnboarding::for($request->user())]);
    }

    public function save(Request $request)
    {
        $this->lawyer($request);
        $data = $request->validate(['display_name' => 'required|string|max:150', 'public_phone' => 'nullable|string|max:30', 'office_address' => 'nullable|string|max:500',
            'city' => 'required|string|max:100', 'district' => 'required|string|max:100', 'languages' => 'required|string|max:255', 'legal_areas' => 'required|string|max:500',
            'courts' => 'required|string|max:500', 'practice_summary' => 'nullable|string|max:3000', 'qualifications' => 'required|string|max:1000',
            'experience_years' => 'required|integer|min:0|max:70', 'consultation_modes' => 'required|array|min:1', 'consultation_modes.*' => 'in:'.implode(',', array_keys(self::MODES)),
            'consultation_fee' => 'required|string|max:20', 'revision' => 'nullable|integer']);
        $fee = Money::minor($data['consultation_fee']);
        abort_unless($fee >= 0, 422);
        $list = fn (string $value) => array_values(array_unique(array_filter(array_map('trim', explode(',', $value)))));
        $draft = ['display_name' => $data['display_name'], 'public_phone' => $data['public_phone'] ?? null, 'office_address' => $data['office_address'] ?? null,
            'city' => $data['city'], 'district' => $data['district'], 'languages' => $list($data['languages']), 'legal_areas' => $list($data['legal_areas']),
            'courts' => $list($data['courts']), 'practice_summary' => $data['practice_summary'] ?? null, 'qualifications' => $data['qualifications'],
            'experience_years' => (int) $data['experience_years'], 'consultation_modes' => array_values($data['consultation_modes']), 'consultation_fee_minor' => $fee];
        DB::transaction(function () use ($request, $draft, $data) {
            $profile = DB::table('lawyer_profiles')->where('user_id', $request->user()->id)->lockForUpdate()->first();
            if (! $profile) {
                $id = DB::table('lawyer_profiles')->insertGetId(['user_id' => $request->user()->id, 'draft' => json_encode($draft), 'created_at' => now(), 'updated_at' => now()]);
            } else {
                abort_if(isset($data['revision']) && (int) $data['revision'] !== $profile->revision, 409, 'Profile changed elsewhere. Reload before saving.');
                abort_if($profile->status === 'pending_review', 409, 'This revision is under review. Wait for the decision before editing.');
                DB::table('lawyer_profiles')->where('id', $profile->id)->update(['draft' => json_encode($draft), 'revision' => $profile->revision + 1,
                    'status' => 'draft', 'consented_at' => null, 'updated_at' => now()]);
                $id = $profile->id;
            }
            Audit::record($request->user()->id, 'profile.draft_saved', 'lawyer_profile', $id);
        });

        return back()->with('status', 'Draft saved privately. Any currently published profile stays unchanged until these changes are reviewed.');
    }

    public function submit(Request $request)
    {
        $this->lawyer($request);
        $request->validate(['publication_consent' => 'accepted', 'revision' => 'required|integer']);
        abort_unless($this->approved($request->user()->id), 403, 'Credential approval is required before publication.');
        DB::transaction(function () use ($request) {
            $profile = DB::table('lawyer_profiles')->where('user_id', $request->user()->id)->lockForUpdate()->first();
            abort_unless($profile && in_array($profile->status, ['draft', 'changes_requested'], true), 409, 'Nothing to submit.');
            abort_unless($profile->revision === (int) $request->revision, 409, 'Profile changed. Reload before submitting.');
            DB::table('lawyer_profiles')->where('id', $profile->id)->update(['status' => 'pending_review', 'consented_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user()->id, 'profile.submitted_for_publication', 'lawyer_profile', $profile->id);
        });

        return back()->with('status', 'Submitted for review with your publication consent.');
    }

    public function visibility(Request $request)
    {
        $this->lawyer($request);
        $data = $request->validate(['visible' => 'required|boolean']);
        $profile = DB::table('lawyer_profiles')->where('user_id', $request->user()->id)->first();
        abort_unless($profile && $profile->published, 409, 'No published profile.');
        DB::table('lawyer_profiles')->where('id', $profile->id)->update(['visible' => (bool) $data['visible'], 'updated_at' => now()]);
        Audit::record($request->user()->id, $data['visible'] ? 'profile.shown' : 'profile.hidden', 'lawyer_profile', $profile->id);

        return back()->with('status', $data['visible'] ? 'Profile visible in the directory again.' : 'Profile hidden from new directory searches. Existing commitments are unaffected.');
    }

    /** Admin decision; reviewer authority is checked by the Admin application's capability middleware. */
    public static function decide(Request $request, int $id): void
    {
        $data = $request->validate(['decision' => 'required|in:published,changes_requested', 'reason' => 'required|string|min:5|max:2000', 'revision' => 'required|integer']);
        DB::transaction(function () use ($request, $data, $id) {
            $profile = DB::table('lawyer_profiles')->where('id', $id)->lockForUpdate()->first();
            abort_unless($profile, 404);
            abort_unless($profile->status === 'pending_review' && $profile->revision === (int) $data['revision'], 409, 'Profile changed or was already reviewed.');
            $user = DB::table('users')->find($profile->user_id);
            if ($data['decision'] === 'published') {
                abort_unless($user->account_status === 'active' && DB::table('lawyer_applications')->where(['user_id' => $user->id, 'status' => 'approved'])->exists(), 409, 'Only active approved lawyers can be published.');
                $draft = json_decode($profile->draft, true);
                DB::table('lawyer_profiles')->where('id', $id)->update(['status' => 'published', 'published' => $profile->draft, 'published_revision' => $profile->revision,
                    'city' => $draft['city'], 'district' => $draft['district'], 'review_reason' => $data['reason'], 'updated_at' => now()]);
            } else {
                DB::table('lawyer_profiles')->where('id', $id)->update(['status' => 'changes_requested', 'review_reason' => $data['reason'], 'updated_at' => now()]);
            }
            DB::table('profile_reviews')->insert(['lawyer_profile_id' => $id, 'reviewer_id' => $request->user()->id, 'revision' => $profile->revision,
                'decision' => $data['decision'], 'reason' => $data['reason'], 'snapshot' => $profile->draft, 'created_at' => now()]);
            Audit::record($request->user()->id, 'profile.'.$data['decision'], 'lawyer_profile', $id);
            Notices::send($profile->user_id, 'profile.review.'.$id.'.'.$profile->revision, 'Your public profile review has a decision.', '/profile');
        });
    }

    // ---- Availability -------------------------------------------------------

    public function availability(Request $request)
    {
        $this->lawyer($request);
        $filters = $request->validate([
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d|after_or_equal:from_date',
        ]);
        $tz = config('workspace.display_timezone');
        $query = DB::table('availability_slots')->where('user_id', $request->user()->id)->where('ends_at', '>', now());
        if (! empty($filters['from_date'])) {
            $fromUtc = Carbon::createFromFormat('Y-m-d', $filters['from_date'], $tz)->startOfDay()->utc();
            $query->where('starts_at', '>=', $fromUtc);
        }
        if (! empty($filters['to_date'])) {
            $toUtc = Carbon::createFromFormat('Y-m-d', $filters['to_date'], $tz)->addDay()->startOfDay()->utc();
            $query->where('starts_at', '<', $toUtc);
        }
        $slots = $query->orderBy('starts_at')->paginate(10)->withQueryString();
        $profile = DB::table('lawyer_profiles')->where('user_id', $request->user()->id)->first();
        $draft = $profile ? json_decode($profile->published ?? $profile->draft, true) : [];

        return view('platform::availability', ['slots' => $slots, 'draft' => $draft, 'modes' => self::MODES, 'approved' => $this->approved($request->user()->id), 'filters' => $filters]);
    }

    public function addSlot(Request $request)
    {
        $this->lawyer($request);
        abort_unless($this->approved($request->user()->id), 403, 'Credential approval is required.');
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'start' => 'required|date_format:H:i', 'duration' => 'required|integer|min:15|max:240',
            'mode' => 'required|in:'.implode(',', array_keys(self::MODES)), 'fee' => 'required|string|max:20']);
        $fee = Money::minor($data['fee']);
        abort_unless($fee >= 0, 422);
        $starts = Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['start'], config('workspace.display_timezone'))->utc();
        $ends = $starts->copy()->addMinutes((int) $data['duration']);
        abort_unless($starts->isFuture(), 422, 'Availability must be in the future.');
        DB::transaction(function () use ($request, $starts, $ends, $data, $fee) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            // Overlapping ranges conflict even when the slots differ.
            abort_if(DB::table('availability_slots')->where('user_id', $request->user()->id)->whereIn('status', ['open', 'reserved', 'booked'])
                ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->exists(), 409, 'This time overlaps existing availability.');
            $id = DB::table('availability_slots')->insertGetId(['user_id' => $request->user()->id, 'starts_at' => $starts, 'ends_at' => $ends, 'mode' => $data['mode'],
                'fee_minor' => $fee, 'currency' => 'INR', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            Audit::record($request->user()->id, 'availability.created', 'availability_slot', $id);
        });

        return back()->with('status', 'Availability saved. The fee shown is fixed for this slot even if your profile fee changes later.');
    }

    public function addBulkSlots(Request $request)
    {
        $this->lawyer($request);
        abort_unless($this->approved($request->user()->id), 403, 'Credential approval is required.');
        $data = $request->validate([
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'window_start' => 'required|date_format:H:i',
            'window_end' => 'required|date_format:H:i',
            'duration' => 'required|integer|min:15|max:240',
            'days' => 'nullable|array',
            'days.*' => 'integer|between:0,6',
            'mode' => 'required|in:'.implode(',', array_keys(self::MODES)),
            'fee' => 'required|string|max:20',
        ]);
        $fee = Money::minor($data['fee']);
        abort_unless($fee >= 0, 422);

        $tz = config('workspace.display_timezone');
        $firstDay = Carbon::createFromFormat('Y-m-d', $data['start_date'], $tz)->startOfDay();
        $lastDay = Carbon::createFromFormat('Y-m-d', $data['end_date'], $tz)->startOfDay();
        abort_unless($firstDay->diffInDays($lastDay) <= 90, 422, 'Date range cannot exceed 90 days at once.');

        $duration = (int) $data['duration'];
        $sampleStart = Carbon::createFromFormat('Y-m-d H:i', $data['start_date'].' '.$data['window_start'], $tz);
        $sampleEnd = Carbon::createFromFormat('Y-m-d H:i', $data['start_date'].' '.$data['window_end'], $tz);
        abort_unless($sampleEnd->greaterThanOrEqualTo($sampleStart->copy()->addMinutes($duration)), 422, 'End time must allow at least one slot of the chosen duration.');

        $allowedDays = ! empty($data['days']) ? array_map('intval', $data['days']) : [0, 1, 2, 3, 4, 5, 6];
        $candidates = [];
        for ($day = $firstDay->copy(); $day->lte($lastDay); $day->addDay()) {
            if (! in_array($day->dayOfWeek, $allowedDays, true)) {
                continue;
            }
            $cursor = Carbon::createFromFormat('Y-m-d H:i', $day->format('Y-m-d').' '.$data['window_start'], $tz);
            $limit = Carbon::createFromFormat('Y-m-d H:i', $day->format('Y-m-d').' '.$data['window_end'], $tz);
            while ($cursor->copy()->addMinutes($duration)->lte($limit)) {
                $starts = $cursor->copy()->utc();
                $ends = $cursor->copy()->addMinutes($duration)->utc();
                if ($starts->isFuture()) {
                    $candidates[] = ['starts' => $starts, 'ends' => $ends];
                }
                $cursor->addMinutes($duration);
            }
        }
        abort_unless(count($candidates) > 0, 422, 'No future time slots matched the selected dates, days and time window.');

        $result = DB::transaction(function () use ($request, $candidates, $data, $fee) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $created = 0;
            $skipped = 0;
            $firstId = null;
            foreach ($candidates as $slot) {
                $overlaps = DB::table('availability_slots')->where('user_id', $request->user()->id)
                    ->whereIn('status', ['open', 'reserved', 'booked'])
                    ->where('starts_at', '<', $slot['ends'])->where('ends_at', '>', $slot['starts'])->exists();
                if ($overlaps) {
                    $skipped++;
                    continue;
                }
                $id = DB::table('availability_slots')->insertGetId([
                    'user_id' => $request->user()->id, 'starts_at' => $slot['starts'], 'ends_at' => $slot['ends'],
                    'mode' => $data['mode'], 'fee_minor' => $fee, 'currency' => 'INR', 'status' => 'open',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $firstId ??= $id;
                $created++;
            }
            if ($firstId) {
                Audit::record($request->user()->id, 'availability.bulk_created', 'availability_slot', $firstId);
            }

            return ['created' => $created, 'skipped' => $skipped];
        });

        abort_unless($result['created'] > 0, 409, 'All matching time slots overlap existing availability.');
        $message = $result['created'].' time slot(s) added.'
            .($result['skipped'] > 0 ? ' '.$result['skipped'].' overlapping slot(s) were skipped.' : '');

        return back()->with('status', $message);
    }

    public function editSlot(Request $request, int $id)
    {
        $this->lawyer($request);
        abort_unless($this->approved($request->user()->id), 403, 'Credential approval is required.');
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'start' => 'required|date_format:H:i',
            'duration' => 'required|integer|min:15|max:240',
        ]);
        $starts = Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['start'], config('workspace.display_timezone'))->utc();
        $ends = $starts->copy()->addMinutes((int) $data['duration']);
        abort_unless($starts->isFuture(), 422, 'Availability must be in the future.');

        DB::transaction(function () use ($request, $id, $starts, $ends) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $slot = DB::table('availability_slots')->where(['id' => $id, 'user_id' => $request->user()->id])->lockForUpdate()->first();
            abort_unless($slot && $slot->status === 'open', 409, 'Only open unbooked slots can be edited.');
            abort_if(DB::table('availability_slots')->where('user_id', $request->user()->id)->where('id', '!=', $id)
                ->whereIn('status', ['open', 'reserved', 'booked'])
                ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->exists(), 409, 'This time overlaps existing availability.');
            DB::table('availability_slots')->where('id', $id)->update(['starts_at' => $starts, 'ends_at' => $ends, 'updated_at' => now()]);
            Audit::record($request->user()->id, 'availability.updated', 'availability_slot', $id);
        });

        return back()->with('status', 'Slot date and time updated.');
    }

    public function cancelSlot(Request $request, int $id)
    {
        $this->lawyer($request);
        abort_unless(DB::table('availability_slots')->where(['id' => $id, 'user_id' => $request->user()->id, 'status' => 'open'])->update(['status' => 'cancelled', 'updated_at' => now()]), 409, 'Only open unbooked slots can be withdrawn.');
        Audit::record($request->user()->id, 'availability.cancelled', 'availability_slot', $id);

        return back()->with('status', 'Slot withdrawn.');
    }

    // ---- Public directory ---------------------------------------------------

    private static function listed()
    {
        return DB::table('lawyer_profiles')->join('users', 'users.id', '=', 'lawyer_profiles.user_id')
            ->join('lawyer_applications', 'lawyer_applications.user_id', '=', 'users.id')
            ->where(['lawyer_profiles.visible' => true, 'users.account_status' => 'active', 'lawyer_applications.status' => 'approved'])
            ->whereNotNull('lawyer_profiles.published')->select('lawyer_profiles.*', 'users.public_id');
    }

    public function directory(Request $request)
    {
        $data = $request->validate(['name' => 'nullable|string|max:100', 'city' => 'nullable|string|max:100', 'district' => 'nullable|string|max:100', 'area' => 'nullable|string|max:100',
            'language' => 'nullable|string|max:100', 'court' => 'nullable|string|max:100', 'mode' => 'nullable|in:'.implode(',', array_keys(self::MODES))]);
        $profiles = self::listed()->when($data['city'] ?? null, fn ($q, $v) => $q->where('lawyer_profiles.city', $v))
            ->when($data['district'] ?? null, fn ($q, $v) => $q->where('lawyer_profiles.district', $v))->orderBy('lawyer_profiles.id')->get()
            ->map(fn ($row) => [...collect(json_decode($row->published, true))->except('public_phone')->all(), 'public_id' => $row->public_id])
            ->filter(fn ($p) => self::contains([$p['display_name']], $data['name'] ?? null)
                && self::contains($p['legal_areas'], $data['area'] ?? null) && self::contains($p['languages'], $data['language'] ?? null)
                && self::contains($p['courts'], $data['court'] ?? null) && (empty($data['mode']) || in_array($data['mode'], $p['consultation_modes'], true)))->values();

        $page = max(1, (int) $request->query('page', 1));
        $profiles = (new LengthAwarePaginator($profiles->forPage($page, 12)->values(), $profiles->count(), 12, $page,
            ['path' => $request->url(), 'query' => collect($request->query())->except('page')->all()]));

        return view('platform::directory', ['profiles' => $profiles, 'filters' => $data, 'modes' => self::MODES]);
    }

    private static function contains(array $values, ?string $needle): bool
    {
        return ! $needle || collect($values)->contains(fn ($value) => mb_stripos($value, $needle) !== false);
    }

    public function show(string $publicId)
    {
        $row = self::listed()->where('users.public_id', $publicId)->first();
        abort_unless($row, 404);
        $slots = DB::table('availability_slots')->where(['user_id' => $row->user_id, 'status' => 'open'])->where('starts_at', '>', now())->orderBy('starts_at')->limit(20)->get();

        return view('platform::lawyer-public', ['profile' => collect(json_decode($row->published, true))->except('public_phone')->all(), 'publicId' => $row->public_id, 'slots' => $slots, 'modes' => self::MODES,
            'bookable' => Payments::enabled() && auth()->check() && auth()->user()->account_type === 'client' && auth()->user()->hasVerifiedEmail()]);
    }
}
