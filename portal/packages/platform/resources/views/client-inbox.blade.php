@extends('platform::layout')
@section('content')
<h2>Shared with me</h2><p class="muted">A practice link alone grants no case-library access. You see only what a practice explicitly shares.</p>
@foreach($links as $link)<div class="card"><h3>Confirm practice relationship</h3><p>{{ $link->name }} asked to link your account to their client record.</p><form method="post" action="/client-links/{{ $link->id }}/confirm">@csrf<button>Confirm this practice link</button></form></div>@endforeach
@if($requests->isNotEmpty())<h3>Documents to review</h3>@foreach($requests as $item)<article class="card"><h3>{{ $item->title }} (version {{ $item->revision }})</h3><p>{{ $item->practice }} · <span class="badge">{{ $item->status }}</span></p>
@if(in_array($item->status, ['pending','confirmed']))<p><a href="/confirmations/{{ $item->id }}/preview" target="_blank" rel="noopener">Read the document (PDF)</a></p>@endif
@if($item->status === 'pending')<form method="post" action="/confirmations/{{ $item->id }}">@csrf<label>Note to the practice (optional)<textarea name="note" maxlength="2000"></textarea></label><label><span><input type="checkbox" name="confirm_details" value="1"> I have read this version and confirm the details about me are correct.</span></label><div class="actions"><button name="decision" value="confirmed">Confirm details</button><button name="decision" value="declined" class="secondary">Decline / request correction</button></div></form>@elseif($item->status === 'superseded')<p class="hint">The practice changed the document after this request; a new request is needed.</p>@endif</article>@endforeach @endif
<h3>Shared updates</h3>
@forelse($updates as $update)<article class="card"><h3>{{ $update->title }}</h3><p class="prewrap">{{ $update->body }}</p><small>Shared {{ \Illuminate\Support\Carbon::parse($update->created_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST</small></article>@empty<p>No explicitly shared updates.</p>@endforelse
<h3>Shared files</h3>
@forelse(($sharedFiles ?? collect()) as $file)<div class="card">@include('platform::partials.file-row')</div>@empty<p>No files shared with you yet.</p>@endforelse
<p><a href="/files">Manage all my files &amp; submissions →</a></p>
@endsection
