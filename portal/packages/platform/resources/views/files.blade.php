@extends('platform::layout')
@section('content')
<h2>My files</h2><p class="muted">Your uploads are private. Practices only see files you explicitly submit, and only until you withdraw them.</p>
@include('platform::partials.upload', ['action' => '/files', 'heading' => 'Upload to My Files'])
<div class="card"><h3>My Files</h3>@forelse($mine as $file)@include('platform::partials.file-row')
<div class="actions">@if($file->scan_status === 'clean' && $relationships->isNotEmpty())<form method="post" action="/files/{{ $file->id }}/submit">@csrf<label>Submit to confirmed practice<select name="practice_client_id">@foreach($relationships as $relationship)<option value="{{ $relationship->id }}">{{ $relationship->name }}</option>@endforeach</select></label><label><span><input type="checkbox" name="confirm_recipient" value="1" required> Share only this file with the selected practice.</span></label><button>Submit file</button></form>@endif
<form method="post" action="/files/{{ $file->id }}/delete">@csrf<button class="secondary">Delete</button></form></div>@empty<p>No files yet.</p>@endforelse @include('platform::partials.pager', ['pager' => $mine])</div>
<div class="card"><h3>Shared With Me</h3>@forelse($shared as $file)@include('platform::partials.file-row')@empty<p>Nothing has been explicitly shared with you.</p>@endforelse @include('platform::partials.pager', ['pager' => $shared])</div>
<div class="card"><h3>My submissions</h3>@forelse($submissions as $submission)<p>{{ $submission->original_name }} → {{ $submission->practice }} · {{ $submission->revoked_at ? 'Withdrawn' : 'Submitted' }}</p>@if(!$submission->revoked_at)<form method="post" action="/file-shares/{{ $submission->id }}/withdraw">@csrf<button class="secondary">Withdraw future access</button></form>@endif @empty<p>No submissions.</p>@endforelse</div>
@endsection
