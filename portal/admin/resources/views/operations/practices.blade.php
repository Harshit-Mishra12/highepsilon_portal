@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
@php($fmt = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t, 'UTC')->timezone($tz)->format('d M Y H:i').' IST' : '—')
@php($mayPlan = \HighEpsilon\Platform\Support\AdminAccess::can(auth()->user(), 'manage_plans'))
<h2>Practice and seat overview</h2><p class="muted">Operational metadata. Private case text and notes are not included.</p>
@foreach($practices as $practice)
@php($c = $capacity[$practice->id])
<article class="card"><div class="heading"><h3>{{ $practice->name }}</h3><span>@if($practice->is_demo)<span class="badge">LOCAL DEMO · no verified payment</span> @endif<span class="badge">{{ ['none' => 'No plan', 'active' => 'Active', 'expired' => 'Expired', 'upcoming' => 'Not started'][$c['state']] }}</span></span></div>
<div class="status-grid"><article><span>SEATS IN USE</span><strong>{{ $c['used'] }}</strong></article><article><span>RESERVED</span><strong>{{ $c['reserved'] }}</strong></article><article><span>AVAILABLE</span><strong>{{ $c['available'] ?? '—' }}</strong></article><article><span>CAPACITY</span><strong>{{ $c['seats'] ?? '—' }}</strong></article></div>
<p>Source: {{ $c['source'] ?? 'none' }} · {{ $fmt($c['starts_at']) }} → {{ $fmt($c['expires_at']) }}@if($c['days_left'] !== null) · {{ $c['days_left'] }} day(s) left @endif</p>
@if($c['state'] === 'expired')<div class="notice">The term has ended. History stays readable and existing commitments continue; new restricted work needs a renewal.</div>@endif
@if($c['used'] + $c['reserved'] > ($c['seats'] ?? PHP_INT_MAX))<div class="notice error">Used and reserved seats exceed capacity. Resolve this before any downgrade or reactivation.</div>@endif
@if($mayPlan)
@if($canRecord)
<details><summary>Record a plan term</summary>
<form method="post" action="/practices/{{ $practice->id }}/plan">@csrf
<label>Lawyer seats (owner and juniors included)<input type="number" name="lawyer_seats" min="{{ max(1, $c['used'] + $c['reserved']) }}" max="500" required value="{{ $c['seats'] ?? max(1, $c['used']) }}"></label>
<label>Term ends on (IST)<input type="date" name="expires_on" required></label>
<label>Verified payment reference<input name="payment_reference" required minlength="4" maxlength="120"></label>
<label>Reason<textarea name="reason" required minlength="10" maxlength="2000"></textarea></label>
<label><span><input type="checkbox" name="confirm_verified" value="1" required> I verified this payment outside the platform and the reference is correct.</span></label>
<button>Record plan term</button><p class="hint">Seats cannot be set below the {{ $c['used'] }} in use plus {{ $c['reserved'] }} reserved for pending invitations.</p></form></details>
@else<p class="hint">Recording plan terms by hand is switched off. It is meant for payments verified outside the platform and needs the owner's approval; online payment will activate terms automatically once integrated.</p>@endif
@endif
@php($rows = $history[$practice->id] ?? collect())
@if($rows->isNotEmpty())<details><summary>Plan history ({{ $rows->count() }})</summary>@foreach($rows as $row)<p>{{ $fmt($row->created_at) }} · {{ str_replace('_', ' ', $row->action) }} · {{ $row->lawyer_seats }} seats · until {{ $fmt($row->expires_at) }} · {{ $row->source }}@if($row->payment_reference) · ref {{ $row->payment_reference }}@endif @if($row->actor_name) · by {{ $row->actor_name }}@endif @if($row->reason)<br><span class="hint">{{ $row->reason }}</span>@endif</p>@endforeach</details>@endif
</article>
@endforeach
@include('platform::partials.pager', ['pager' => $practices])
@endsection
