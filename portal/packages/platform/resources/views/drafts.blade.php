@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<h2>Drafts</h2><p class="muted">Lawyer-led drafting on approved formats. Nothing here generates legal text automatically.</p>
<p><a href="/practices/{{ $practice }}/drafts/create">Start a new draft →</a></p>
@forelse($drafts as $draft)<article class="card"><h3><a href="/practices/{{ $practice }}/drafts/{{ $draft->id }}">{{ $draft->title }}</a></h3><p>{{ \HighEpsilon\Platform\Http\Controllers\DraftController::KINDS[$draft->kind] ?? $draft->kind }} · revision {{ $draft->current_revision }} @if($draft->reference)· case {{ $draft->reference }}@endif · updated {{ \Illuminate\Support\Carbon::parse($draft->updated_at)->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST</p></article>@empty<div class="card">No drafts yet.</div>@endforelse
@include('platform::partials.pager', ['pager' => $drafts])
@endsection
