@extends('platform::layout')
@section('content')
<h2>My practices</h2><p class="muted">Each workspace has its own records, assignments and permissions.</p>
@forelse($practices as $practice)<article class="card"><h3>{{ $practice->name }}</h3><p>{{ str_replace('_',' ',$practice->role) }} @if($practice->is_demo) · LOCAL DEMO @endif</p><a href="/practices/{{ $practice->id }}">Open practice →</a></article>@empty<p>No active practice membership yet.</p>@endforelse
@if(auth()->user()->account_type === 'lawyer')<div class="card"><h3>Create an independent practice</h3><p>Approved lawyer credentials are required. Creation does not activate a paid plan.</p><form method="post" action="/practices">@csrf<label>Practice name<input name="name" required maxlength="150"></label><button>Create practice</button></form></div>@endif
<div class="card"><h3>Individual invitations</h3>@forelse($invitations as $invitation)<p>{{ $invitation->name }} · {{ str_replace('_',' ',$invitation->role) }} · expires {{ \Illuminate\Support\Carbon::parse($invitation->expires_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST</p><form method="post" action="/team-invitations/{{ $invitation->id }}/accept">@csrf<button>Accept eligible invitation</button></form>@empty<p>No pending invitations for your verified email.</p>@endforelse</div>
@endsection
