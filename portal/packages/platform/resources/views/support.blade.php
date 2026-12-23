@extends('platform::layout')
@section('content')
<h2>Support</h2><p class="muted">Only you and assigned support staff can see your tickets. Never share passwords or one-time codes.</p>
@forelse($tickets as $ticket)<article class="card"><h3><a href="/support/{{ $ticket->id }}">{{ $ticket->subject }}</a></h3><p>{{ $categories[$ticket->category] ?? $ticket->category }} · <span class="badge">{{ str_replace('_',' ',$ticket->status) }}</span></p></article>
@empty<div class="card">You have no support tickets.</div>@endforelse
@include('platform::partials.pager', ['pager' => $tickets])
<section class="card"><h3>New ticket</h3><form method="post" action="/support" class="compact-form">@csrf
<div class="grid-2"><label>Topic<select name="category">@foreach($categories as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<label>Subject<input name="subject" required maxlength="150" value="{{ old('subject') }}"></label></div>
<label>Describe the problem<textarea name="body" rows="3" required maxlength="5000">{{ old('body') }}</textarea></label><div class="actions"><button>Send to support</button></div></form></section>
@endsection
