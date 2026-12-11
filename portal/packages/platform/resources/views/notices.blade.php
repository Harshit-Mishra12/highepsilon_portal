@extends('platform::layout')
@section('content')
<h2>Notifications</h2><p class="muted">Notices contain no case facts or payment details; open them to view the record you are permitted to see.</p>
@if(config('platform.surface') === 'website')@include('platform::partials.web-push', ['button' => true])@endif
<form method="post" action="/notifications/read-all">@csrf<button class="secondary">Mark all as read</button></form>
@forelse($notices as $notice)<article class="card"><p>@if(!$notice->read_at)<span class="badge">new</span> @endif{{ $notice->title }}</p><small>{{ \Illuminate\Support\Carbon::parse($notice->created_at)->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST</small> · <a href="/notifications/{{ $notice->id }}">Open</a></article>@empty<div class="card">No notifications.</div>@endforelse
@include('platform::partials.pager', ['pager' => $notices])
@endsection
