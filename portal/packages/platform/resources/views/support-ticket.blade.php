@extends('platform::layout')
@section('content')
<p><a href="/support">← Support</a></p>
<h2>{{ $ticket->subject }}</h2><p class="muted">{{ $categories[$ticket->category] ?? $ticket->category }} · <span class="badge">{{ str_replace('_',' ',$ticket->status) }}</span>@if($staff) · requester {{ $ticket->requester }} ({{ $ticket->account_type }}, {{ $ticket->requester_email }})@endif</p>
@foreach($replies as $reply)<article class="card"><small>{{ $reply->name }}@if($reply->account_type==='admin') (support)@endif · {{ \Illuminate\Support\Carbon::parse($reply->created_at,'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST</small><p class="prewrap">{{ $reply->body }}</p></article>@endforeach
@if($staff)
<section class="card"><h3>Respond</h3><form method="post" action="/support/{{ $ticket->id }}">@csrf<label>Reply to requester (optional)<textarea name="body" maxlength="5000"></textarea></label>
<div class="grid-2"><label>Status<select name="status">@foreach(\HighEpsilon\Platform\Http\Controllers\SupportController::STATUSES as $key=>$label)<option value="{{ $key }}" @selected($ticket->status===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Assigned to<select name="assigned_to"><option value="">Unassigned</option>@foreach($staffList as $person)<option value="{{ $person->id }}" @selected($ticket->assigned_to===$person->id)>{{ $person->name }}</option>@endforeach</select></label></div><button>Save</button></form></section>
@elseif($ticket->status !== 'closed')
<form method="post" action="/support/{{ $ticket->id }}">@csrf<label>Reply<textarea name="body" required maxlength="5000"></textarea></label><button>Send reply</button></form>
@else<p class="hint">This ticket is closed. Open a new ticket if you still need help.</p>@endif
@endsection
