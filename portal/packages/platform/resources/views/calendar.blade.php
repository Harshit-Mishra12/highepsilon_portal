@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
@include('platform::workspace-nav')<h2>Practice calendar</h2><p class="muted">Times shown in IST. Court dates are practice-entered, not retrieved from a government source.</p>
@if($links = \HighEpsilon\Platform\Api\Chrome::officialLinks())<p class="hint">Official portals (external): @foreach($links as $label => $url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $label }}</a> @endforeach</p>@endif
@forelse($events as $event)<article class="card"><h3>{{ $event->title }}</h3><p>{{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($tz)->format('D d M Y H:i') }} IST · {{ $event->type }} · {{ $event->source }}</p>@if($event->venue)<p>{{ $event->venue }}</p>@endif<a href="/practices/{{ $practice }}/cases/{{ $event->legal_case_id }}">Open permitted case</a></article>@empty<p>No permitted calendar events.</p>@endforelse
@include('platform::partials.pager', ['pager' => $events])
<h3>Tasks and deadlines</h3>@forelse($tasks as $task)<p>{{ \Illuminate\Support\Carbon::parse($task->deadline)->timezone($tz)->format('D d M Y H:i') }} IST · {{ $task->title }} · {{ str_replace('_',' ',$task->status) }}</p>@empty<p>No permitted tasks.</p>@endforelse
@endsection
