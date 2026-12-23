@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<div class="dash-head">
  <div><h2>Drafts</h2><p class="dash-sub">Lawyer-led drafting on approved formats. Nothing here generates legal text automatically.</p></div>
  <a class="button small" href="/practices/{{ $practice }}/drafts/create">Start a new draft →</a>
</div>
@if($drafts->isEmpty())
  <div class="card compact-card"><p class="muted" style="margin:0">No drafts yet.</p></div>
@else
  <div class="lawyer-grid">
    @foreach($drafts as $draft)
      <article class="card lawyer-card">
        <div class="lawyer-card-head">
          <div class="lawyer-card-title">
            <h3><a href="/practices/{{ $practice }}/drafts/{{ $draft->id }}">{{ $draft->title }}</a></h3>
            <p>{{ \HighEpsilon\Platform\Http\Controllers\DraftController::KINDS[$draft->kind] ?? $draft->kind }} @if($draft->reference)· case {{ $draft->reference }}@endif</p>
          </div>
          <span class="badge">r{{ $draft->current_revision }}</span>
        </div>
        <div class="lawyer-card-foot">
          <span class="hint">Updated {{ \Illuminate\Support\Carbon::parse($draft->updated_at)->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST</span>
          <a class="button secondary small" href="/practices/{{ $practice }}/drafts/{{ $draft->id }}">Open draft →</a>
        </div>
      </article>
    @endforeach
  </div>
@endif
@include('platform::partials.pager', ['pager' => $drafts])
@endsection
