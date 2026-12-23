@extends('platform::layout')
@section('content')
<p><a href="/my-documents">← My documents</a></p>
<h2>New application</h2>
@if($rate)<div class="notice">Writing, saving and previewing are free. The final PDF costs INR {{ \HighEpsilon\Platform\Support\Money::format($rate->rate_minor) }} per page, plus tax.</div>@endif
<form method="get" action="/my-documents/create" class="card filter-card"><div class="filter-grid">
@foreach(['state' => ['State', $states], 'department' => ['Department', $departments], 'type' => ['Application type', $types]] as $key => [$label, $options])
<label>{{ $label }}<select name="{{ $key }}"><option value="">All</option>@foreach($options as $option)<option @selected(($filters[$key] ?? '') === $option)>{{ $option }}</option>@endforeach</select></label>
@endforeach
<div class="filter-actions"><button class="secondary small">Show formats</button></div></div></form>
@forelse($formats as $format)
<section class="card"><h3>{{ $format->title }}</h3>
<p class="muted">{{ $format->state }}{{ $format->district ? ', '.$format->district : '' }}@if($format->department) · {{ $format->department }}@endif @if($format->application_type) · {{ $format->application_type }}@endif · version {{ $format->revision }}</p>
@if($format->is_sample)<div class="notice error">SYNTHETIC SAMPLE FORMAT — not legally reviewed. For local testing only.</div>@endif
@if($format->usage_guidance)<p class="prewrap">{{ $format->usage_guidance }}</p>@endif
@if($format->attachments)<p><strong>Supporting documents to keep ready:</strong> {{ implode(', ', $format->attachments) }}</p>@endif
<form method="post" action="/my-documents">@csrf<input type="hidden" name="template_revision_id" value="{{ $format->id }}">
<label>Name this application<input name="title" required maxlength="200" value="{{ \Illuminate\Support\Str::limit($format->title, 190, '') }}"></label><button>Use this format</button></form></section>
@empty
<div class="notice">No approved formats match. You can still write your own application below.</div>
@endforelse
<section class="card"><h3>Write your own application</h3><p class="hint">Start with a blank page and type or dictate the text.</p>
<form method="post" action="/my-documents">@csrf<label>Name this application<input name="title" required maxlength="200"></label><button class="secondary">Start blank application</button></form></section>
@endsection
