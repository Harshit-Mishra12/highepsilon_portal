@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<h2>Practice Workspace files</h2><p class="muted">Case files appear only for cases you can access. Private credential documents are never listed here.</p>
@include('platform::partials.upload', ['action' => "/practices/$practice/files", 'heading' => 'Upload a practice-level file'])
<div class="card"><h3>Practice and case files</h3>@forelse($files as $file)@include('platform::partials.file-row')<p class="hint">{{ $file->legal_case_id ? 'Case file' : 'Practice file' }} @if($file->legal_case_id)· <a href="/practices/{{ $practice }}/cases/{{ $file->legal_case_id }}">Open case</a>@endif</p>@empty<p>No files.</p>@endforelse
@include('platform::partials.pager', ['pager' => $files])</div>
<div class="card"><h3>Client submissions</h3>@forelse($submissions as $file)@include('platform::partials.file-row')<p class="hint">Submitted by {{ $file->client_name }}</p>@empty<p>No active Client submissions.</p>@endforelse</div>
@endsection
