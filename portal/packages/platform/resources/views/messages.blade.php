@extends('platform::layout')
@section('content')
<h2>Messages</h2><p class="muted">Conversations exist only for confirmed bookings, confirmed practice–Client links and firm groups. Access follows the current booking, link, case assignment and team membership.</p>
@forelse($conversations as $item)<article class="card"><h3><a href="/messages/{{ $item->id }}">{{ $item->type === 'firm_group' ? $item->title : $item->title.' · '.$item->practice }}</a> @if($item->unread)<span class="badge">{{ $item->unread }} new</span>@endif</h3><p class="muted">{{ $item->type === 'firm_group' ? 'Firm group · '.$item->practice : ($item->type === 'booking' ? 'Consultation booking' : 'Practice–Client conversation') }}</p></article>
@empty<div class="card">No conversations yet.</div>@endforelse
@if($startable->isNotEmpty())<section class="card"><h3>Start a conversation</h3>@foreach($startable as $item)<form method="post" action="/messages/start/{{ $item->id }}" class="actions">@csrf<span>{{ $item->label }}</span><button class="secondary">Open chat</button></form>@endforeach</section>@endif
@endsection
