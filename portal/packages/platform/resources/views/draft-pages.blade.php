@extends('platform::layout')
@section('content')
@include('platform::workspace-nav', ['practice' => $practice, 'member' => \OmEpsilon\Platform\Support\PracticeAccess::membership(auth()->user(), (int) $practice)])
<h2>Page count</h2>
<section class="card"><p><strong>{{ $draft->title }}</strong> · revision {{ $revision->revision }}</p>
<div class="status-grid"><article><span>PAGES (A4)</span><strong>{{ $pages }}</strong></article></div>
<p class="hint">The same canonical layout and pagination are used for the preview, signature placement and the final PDF, so this number will not change unless the text, details or format change. Any edit creates a new revision with its own count.</p>
<div class="actions"><a class="button" href="{{ $base }}/revisions/{{ $revision->revision }}/preview" target="_blank" rel="noopener">Open the PDF preview</a><a href="{{ $base }}">Back to the draft</a></div></section>
@endsection
