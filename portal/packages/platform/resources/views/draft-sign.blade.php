@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
@php($base = "/practices/$practice/drafts/{$draft->id}/revisions/{$record->revision}")
<h2>Place Signature Image — revision {{ $record->revision }}</h2>
<p class="muted">A Signature Image is a visual imprint of your own handwritten signature. It is not a digital signature, DSC or Aadhaar eSign. This document has {{ $pages }} canonical A4 page(s).</p>
@if($images->isEmpty())<div class="notice">You have no saved signature image. <a href="/signatures">Capture or upload your own signature →</a></div>@else
<form method="post" action="{{ $base }}/sign" class="card" id="placement">@csrf
<label>My signature image<select name="signature_image_id" id="sig-image">@foreach($images as $image)<option value="{{ $image->id }}" data-ratio="{{ $image->height / max(1,$image->width) }}">Image #{{ $image->id }} ({{ \Illuminate\Support\Carbon::parse($image->created_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST)</option>@endforeach</select></label>
<label>Pages (“all” or comma-separated numbers, e.g. 1,{{ $pages }})<input name="pages" id="sig-pages" value="{{ $pages }}" required></label>
<div class="grid-2"><label>Left (mm from page edge)<input type="number" step="0.5" name="x" id="sig-x" value="135" required></label><label>Top (mm from page edge)<input type="number" step="0.5" name="y" id="sig-y" value="240" required></label><label>Width (mm)<input type="number" step="0.5" min="15" max="120" name="w" id="sig-w" value="45" required></label></div>
<div class="page-box" id="page-box" title="Drag the signature to position it"><img id="sig-drag" alt="Your signature image" src="/signatures/{{ $images->first()->id }}/image" draggable="false"></div>
<p id="sig-warning" class="notice error" hidden></p>
<p><button type="submit" formaction="{{ $base }}/sign/preview" formmethod="get" formtarget="_blank" class="secondary">Preview stamped PDF</button></p>
<label><span><input type="checkbox" name="consent" value="1" required> I confirm these placements of my own Signature Image on revision {{ $record->revision }} only. Any later edit creates a new unsigned revision.</span></label>
<button>Confirm all placements</button></form>@endif
<p><a href="/practices/{{ $practice }}/drafts/{{ $draft->id }}?revision={{ $record->revision }}">← Back to draft</a></p>
<script src="{{ asset('js/signature.js') }}" defer></script>
@endsection
