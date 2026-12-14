@extends('platform::layout')
@section('content')
@php($practice=$record->id)
@include('platform::workspace-nav')
<h2>{{ $record->name }}</h2><p class="muted">{{ str_replace('_',' ',$member->role) }}</p>
<div class="status-grid"><article><span>ACCESSIBLE CASES</span><strong>{{ $cases->count() }}</strong></article><article><span>ACTIVE CASES</span><strong>{{ $cases->where('status','active')->count() }}</strong></article><article><span>PLAN</span><strong>{{ $plan && now()->between($plan->starts_at,$plan->expires_at) ? ($plan->source === 'local_demo' ? 'Local demo' : 'Recorded term') : 'No current entitlement' }}</strong></article></div>
@if(!$plan || now()->gt($plan->expires_at))<div class="notice">Historical permitted records remain readable. New restricted work requires an eligible plan. @if(\HighEpsilon\Platform\Api\Chrome::payments() === 'none')Online payment is not enabled yet.@elseif(\HighEpsilon\Platform\Support\PracticeAccess::allows($member,'manage_team'))<a href="/practices/{{ $practice }}/billing">Choose a plan</a> (payments are simulated for testing).@else Ask your firm administrator to choose a plan.@endif</div>@endif
<div class="card"><h3>Upcoming case dates</h3>@forelse($cases->whereNotNull('next_date')->sortBy('next_date')->take(10) as $case)<p>{{ $case->next_date }} · <a href="/practices/{{ $practice }}/cases/{{ $case->id }}">{{ $case->reference }} — {{ $case->title }}</a></p>@empty<p>No recorded next dates.</p>@endforelse</div>
<div class="card"><h3>Pending assigned tasks</h3>@forelse($tasks as $task)<p>{{ $task->title }} · {{ $task->status }} · {{ $task->deadline }} UTC</p>@empty<p>No pending assigned tasks.</p>@endforelse</div>
@endsection
