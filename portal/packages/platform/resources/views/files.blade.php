@extends('platform::layout')
@section('content')
<div class="dash-head">
  <div>
    <h2>My files</h2>
    <p class="dash-sub">Your uploads are private. Practices only see files you explicitly submit, and only until you withdraw them.</p>
  </div>
</div>

@include('platform::partials.upload', ['action' => '/files', 'heading' => 'Upload to My Files'])

<section class="card compact-card">
  <h3>My Files</h3>
  @forelse($mine as $file)
    <article class="file-item">
      <div class="file-item-head">
        <div class="file-item-info">
          <div class="file-item-title">
            <strong>{{ $file->original_name }}</strong>
            <span class="badge">{{ str_replace('_',' ',$file->scan_status) }}</span>
          </div>
          <p class="file-item-meta">{{ number_format($file->size / 1024, 1) }} KB · {{ str_replace('_',' ',$file->source) }} · uploaded {{ \Illuminate\Support\Carbon::parse($file->created_at)->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST @if($file->tags && $file->tags !== '[]') · tags: {{ implode(', ', json_decode($file->tags, true)) }}@endif</p>
        </div>
        <div class="file-item-actions">
          @if($file->scan_status === 'clean')
            <a class="button secondary small" href="/files/{{ $file->id }}?inline=1" target="_blank" rel="noopener">Preview</a>
            <a class="button secondary small" href="/files/{{ $file->id }}">Download</a>
          @endif
          <form method="post" action="/files/{{ $file->id }}/delete">@csrf<button class="secondary small">Delete</button></form>
        </div>
      </div>
      @if($file->scan_status === 'pending_scan')<p class="hint" style="margin:6px 0 0">Scanning — refresh shortly.</p>
      @elseif($file->scan_status === 'rejected')<p class="hint" style="margin:6px 0 0">Rejected by safety scanning; upload a different file.</p>
      @elseif($file->scan_status !== 'clean')<p class="hint" style="margin:6px 0 0">Scanner unavailable; the file stays blocked until scanning succeeds.</p>@endif
      @if($file->source === 'gps_photo' && !empty($file->capture_meta))
        @php($gps = json_decode($file->capture_meta, true))
        @if(is_array($gps))
          <p class="hint" style="margin:6px 0 0"><strong>GPS:</strong> {{ $gps['latitude'] ?? '—' }}, {{ $gps['longitude'] ?? '—' }}@if(isset($gps['accuracy_m'])) (±{{ $gps['accuracy_m'] }} m)@endif @if(!empty($gps['location_name']))· <strong>Location:</strong> {{ $gps['location_name'] }}@endif @if(!empty($gps['pincode']))· <strong>Pincode:</strong> {{ $gps['pincode'] }}@endif @if(!empty($gps['device_captured_at']))· Captured {{ \Illuminate\Support\Carbon::parse($gps['device_captured_at'])->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST @endif</p>
        @endif
      @endif
      @if($file->scan_status === 'clean' && $relationships->isNotEmpty())
        <details class="file-submit">
          <summary>Share with a practice</summary>
          <form method="post" action="/files/{{ $file->id }}/submit" class="file-submit-bar">@csrf
            <label>Practice<select name="practice_client_id">@foreach($relationships as $relationship)<option value="{{ $relationship->id }}">{{ $relationship->name }}</option>@endforeach</select></label>
            <label class="file-submit-check"><span><input type="checkbox" name="confirm_recipient" value="1" required> Share only this file with the selected practice.</span></label>
            <div class="filter-actions"><button class="small">Submit file</button></div>
          </form>
        </details>
      @endif
    </article>
  @empty
    <p class="muted" style="margin:0">No files yet.</p>
  @endforelse
  @include('platform::partials.pager', ['pager' => $mine])
</section>

<div class="dash-grid">
  <section class="card compact-card">
    <h3>Shared With Me</h3>
    @forelse($shared as $file)
      <div class="file-item">@include('platform::partials.file-row')</div>
    @empty
      <p class="muted" style="margin:0">Nothing has been explicitly shared with you.</p>
    @endforelse
    @include('platform::partials.pager', ['pager' => $shared])
  </section>

  <section class="card compact-card">
    <h3>My submissions</h3>
    @forelse($submissions as $submission)
      <div class="file-item">
        <div class="file-item-head">
          <div class="file-item-info">
            <div class="file-item-title"><strong>{{ $submission->original_name }}</strong> <span class="badge">{{ $submission->revoked_at ? 'Withdrawn' : 'Submitted' }}</span></div>
            <p class="file-item-meta">To {{ $submission->practice }}</p>
          </div>
          @if(!$submission->revoked_at)
            <div class="file-item-actions"><form method="post" action="/file-shares/{{ $submission->id }}/withdraw">@csrf<button class="secondary small">Withdraw future access</button></form></div>
          @endif
        </div>
      </div>
    @empty
      <p class="muted" style="margin:0">No submissions.</p>
    @endforelse
  </section>
</div>
@endsection
