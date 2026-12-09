@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Audit events</h2>
<p class="muted">Recorded events cannot be edited or deleted. Times are shown in IST; the IP address is what the server observed and is not proof of location.</p>
<form method="get" class="card"><div class="grid-2">
<label>Action starts with<input name="action" value="{{ $filters['action'] ?? '' }}" placeholder="file."></label>
<label>Actor (id or email)<input name="actor" value="{{ $filters['actor'] ?? '' }}"></label>
<label>Practice id<input name="practice" inputmode="numeric" value="{{ $filters['practice'] ?? '' }}"></label>
<label>Record type<input name="subject_type" value="{{ $filters['subject_type'] ?? '' }}" placeholder="stored_file"></label>
<label>Record id<input name="subject_id" value="{{ $filters['subject_id'] ?? '' }}"></label>
<label>From (IST date)<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
<label>To (IST date)<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label></div>
<div class="actions"><button>Filter events</button><a href="/audit?{{ http_build_query(array_filter($filters ?? []) + ['format' => 'csv']) }}">Export these as CSV (max 5,000 rows, recorded in the log)</a></div></form>
@forelse($events as $event)<article class="card"><h3>{{ $event->action }}</h3><p>{{ \Illuminate\Support\Carbon::parse($event->created_at, 'UTC')->timezone($tz)->format('d M Y H:i:s') }} IST · actor {{ $event->actor_id ? '#'.$event->actor_id.($event->actor_email ? ' '.$event->actor_email : '') : 'system' }}@if($event->actor_role) ({{ str_replace('_', ' ', $event->actor_role) }})@endif @if($event->practice_id) · practice #{{ $event->practice_id }}@endif · {{ $event->subject_type }} #{{ $event->subject_id }} · IP {{ $event->ip_address ?? '—' }}</p></article>@empty<p class="hint">No events match.</p>@endforelse
@include('platform::partials.pager', ['pager' => $events])
@endsection
