@extends('platform::layout')
@section('content')
<div class="dash-head">
  <div>
    <h2>Messages</h2>
    <p class="dash-sub">Private conversations for confirmed bookings, linked clients, and firm groups.</p>
  </div>
</div>

<section class="card compact-card messenger-inbox">
@forelse($conversations as $item)
  <a class="inbox-row" href="/messages/{{ $item->id }}">
    <span class="messenger-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($item->title, 0, 1)) }}</span>
    <span class="inbox-body">
      <strong>{{ $item->type === 'firm_group' ? $item->title : $item->title.' · '.$item->practice }}</strong>
      <small>{{ $item->type === 'firm_group' ? 'Firm group · '.$item->practice : ($item->type === 'booking' ? 'Consultation booking' : 'Practice–Client conversation') }}</small>
    </span>
    @if($item->unread)<span class="badge">{{ $item->unread }} new</span>@endif
  </a>
@empty
  <p class="muted" style="margin:0">No conversations yet.</p>
@endforelse
</section>

@if($startable->isNotEmpty())
<section class="card compact-card">
  <h3>Start a conversation</h3>
  <div class="inbox-start">
    @foreach($startable as $item)
      <form method="post" action="/messages/start/{{ $item->id }}" class="inbox-start-row">@csrf
        <span>{{ $item->label }}</span>
        <button class="secondary small">Open chat</button>
      </form>
    @endforeach
  </div>
</section>
@endif
@endsection
