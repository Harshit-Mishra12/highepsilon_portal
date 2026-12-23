@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
@include('platform::workspace-nav')
<div class="dash-head">
  <div><h2>Practice calendar</h2><p class="dash-sub">Times shown in IST. Court dates are practice-entered, not retrieved from a government source.</p></div>
  @if($links = \HighEpsilon\Platform\Api\Chrome::officialLinks())
    <div class="dash-quick">@foreach($links as $label => $url)<a class="button secondary small" href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $label }} ↗</a>@endforeach</div>
  @endif
</div>

<div class="dash-grid">
  <section class="card compact-card">
    <h3>Hearings &amp; meetings</h3>
    @forelse($events as $event)
      <div class="dash-row">
        <span class="time-pill">{{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($tz)->format('D d M Y H:i') }} IST</span>
        <div class="dash-row-body">
          <a href="/practices/{{ $practice }}/cases/{{ $event->legal_case_id }}">{{ $event->title }}</a>
          <small>{{ ucfirst($event->type) }} · {{ $event->source }}@if($event->venue) · {{ $event->venue }}@endif</small>
        </div>
      </div>
    @empty
      <p class="muted" style="margin:0">No permitted calendar events.</p>
    @endforelse
    @include('platform::partials.pager', ['pager' => $events])
  </section>

  <section class="card compact-card">
    <h3>Tasks and deadlines</h3>
    @forelse($tasks as $task)
      <div class="dash-row">
        <span class="time-pill">{{ \Illuminate\Support\Carbon::parse($task->deadline)->timezone($tz)->format('D d M Y H:i') }} IST</span>
        <div class="dash-row-body"><strong>{{ $task->title }}</strong><small>{{ str_replace('_',' ',$task->status) }}</small></div>
      </div>
    @empty
      <p class="muted" style="margin:0">No permitted tasks.</p>
    @endforelse
  </section>
</div>
@endsection
