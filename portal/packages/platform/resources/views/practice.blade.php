@extends('platform::layout')
@section('content')
@php($practice=$record->id)
@php($tz = config('workspace.display_timezone'))
@include('platform::workspace-nav')

<div class="dash-head">
  <div>
    <h2>{{ $record->name }}</h2>
    <p class="dash-sub"><span class="badge">{{ str_replace('_',' ',$member->role) }}</span></p>
  </div>
  <div class="dash-quick">
    <a class="button small" href="/practices/{{ $practice }}/cases">Cases</a>
    <a class="button secondary small" href="/practices/{{ $practice }}/clients">Clients</a>
    @if(\HighEpsilon\Platform\Support\PracticeAccess::allows($member,'legal'))
      <a class="button secondary small" href="/practices/{{ $practice }}/drafts/create">New draft</a>
    @endif
  </div>
</div>

<div class="status-grid compact-tiles">
  <article><span>ACCESSIBLE CASES</span><strong>{{ $cases->count() }}</strong></article>
  <article><span>ACTIVE CASES</span><strong>{{ $cases->where('status','active')->count() }}</strong></article>
  <article><span>PLAN</span><strong>{{ $plan && now()->between($plan->starts_at,$plan->expires_at) ? ($plan->source === 'local_demo' ? 'Local demo' : 'Recorded term') : 'No current entitlement' }}</strong></article>
</div>

@if(!$plan || now()->gt($plan->expires_at))
  <div class="notice compact-notice">Historical permitted records remain readable. New restricted work requires an eligible plan. @if(\HighEpsilon\Platform\Api\Chrome::payments() === 'none')Online payment is not enabled yet.@elseif(\HighEpsilon\Platform\Support\PracticeAccess::allows($member,'manage_team'))<a href="/practices/{{ $practice }}/billing">Choose a plan</a> (payments are simulated for testing).@else Ask your firm administrator to choose a plan.@endif</div>
@endif

<div class="dash-grid">
  <section class="card compact-card">
    <div class="card-head"><h3>Upcoming case dates</h3><a class="card-link" href="/practices/{{ $practice }}/cases">All cases →</a></div>
    @forelse($cases->whereNotNull('next_date')->sortBy('next_date')->take(10) as $case)
      <div class="dash-row">
        <span class="time-pill">{{ $case->next_date }}</span>
        <div class="dash-row-body"><a href="/practices/{{ $practice }}/cases/{{ $case->id }}">{{ $case->reference }} — {{ $case->title }}</a>@if(!empty($case->court))<small>{{ $case->court }}</small>@endif</div>
      </div>
    @empty
      <p class="muted" style="margin:0">No recorded next dates.</p>
    @endforelse
  </section>

  <section class="card compact-card">
    <div class="card-head"><h3>Pending assigned tasks</h3><a class="card-link" href="/practices/{{ $practice }}/calendar">Calendar →</a></div>
    @forelse($tasks as $task)
      <div class="dash-row">
        <span class="time-pill">{{ \Illuminate\Support\Carbon::parse($task->deadline)->timezone($tz)->format('d M H:i') }} IST</span>
        <div class="dash-row-body"><strong>{{ $task->title }}</strong><small>{{ str_replace('_',' ',$task->status) }}</small></div>
      </div>
    @empty
      <p class="muted" style="margin:0">No pending assigned tasks.</p>
    @endforelse
  </section>
</div>
@endsection
