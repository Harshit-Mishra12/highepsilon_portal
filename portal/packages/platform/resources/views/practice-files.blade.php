@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<div class="dash-head">
  <div><h2>Practice Workspace files</h2><p class="dash-sub">Case files appear only for cases you can access. Private credential documents are never listed here.</p></div>
</div>
@include('platform::partials.upload', ['action' => "/practices/$practice/files", 'heading' => 'Upload a practice-level file'])
<div class="dash-grid">
  <section class="card compact-card">
    <h3>Practice and case files</h3>
    @forelse($files as $file)
      <div class="file-item">@include('platform::partials.file-row')
      <p class="hint" style="margin:4px 0 0">{{ $file->legal_case_id ? 'Case file' : 'Practice file' }} @if($file->legal_case_id)· <a href="/practices/{{ $practice }}/cases/{{ $file->legal_case_id }}">Open case →</a>@endif</p></div>
    @empty
      <p class="muted" style="margin:0">No files.</p>
    @endforelse
    @include('platform::partials.pager', ['pager' => $files])
  </section>
  <section class="card compact-card">
    <h3>Client submissions</h3>
    @forelse($submissions as $file)
      <div class="file-item">@include('platform::partials.file-row')
      <p class="hint" style="margin:4px 0 0">Submitted by {{ $file->client_name }}</p></div>
    @empty
      <p class="muted" style="margin:0">No active Client submissions.</p>
    @endforelse
  </section>
</div>
@endsection
