@extends('platform::layout')
@section('content')
<h2>Support queue</h2>
<form method="get" class="actions"><select name="status">@foreach(\HighEpsilon\Platform\Http\Controllers\SupportController::STATUSES as $key=>$label)<option value="{{ $key }}" @selected(($filters['status'] ?? 'open')===$key)>{{ $label }}</option>@endforeach</select><label><span><input type="checkbox" name="mine" value="1" @checked($filters['mine'] ?? false)> Assigned to me</span></label><button>Filter</button></form>
@forelse($tickets as $ticket)<article class="card"><h3><a href="/support/{{ $ticket->id }}">{{ $ticket->subject }}</a></h3><p>{{ $categories[$ticket->category] ?? $ticket->category }} · {{ $ticket->requester }} ({{ $ticket->account_type }}) · {{ $ticket->assignee ?? 'unassigned' }}</p></article>
@empty<div class="card">No tickets in this view.</div>@endforelse
@include('platform::partials.pager', ['pager' => $tickets])
@endsection
