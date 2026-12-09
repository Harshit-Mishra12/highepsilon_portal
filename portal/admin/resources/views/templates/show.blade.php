@extends('platform::layout')
@section('content')
<p><a href="/templates">← Formats</a></p>
<h2>{{ $template->title }} @if($template->is_sample)<span class="badge">SYNTHETIC SAMPLE — not legally reviewed</span>@endif</h2>
<p class="muted">Status {{ $template->status }} · used by {{ $usage }} draft(s). Existing drafts always keep the revision they were created from.</p>
@if($errors->any())<div class="card error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section class="card"><h3>Revisions</h3><table><tr><th>Revision</th><th>Status</th><th>Review</th><th></th></tr>
@foreach($revisions as $item)<tr><td><a href="/templates/{{ $template->id }}?revision={{ $item->revision }}" @if($selected && $selected->id===$item->id) aria-current="page" @endif>r{{ $item->revision }}</a></td><td><span class="badge">{{ $item->status }}</span></td>
<td>@if($item->reviewer_name){{ $item->reviewer_name }} · {{ $item->review_date }}@elseif($item->review_evidence){{ $item->review_evidence }}@else — @endif</td>
<td>@if($item->status==='published' && $template->status==='active')<form method="post" action="/templates/{{ $template->id }}/revisions/{{ $item->revision }}/retire">@csrf<button class="secondary">Retire revision</button></form>@endif</td></tr>@endforeach</table>
@if($template->status==='active' && ! $revisions->contains('status','draft'))<form method="post" action="/templates/{{ $template->id }}/revisions">@csrf<button>Create new draft revision</button></form>@endif</section>
@if($selected)
<section class="card"><h3>Revision {{ $selected->revision }} ({{ $selected->status }})</h3>
@if($problems)<div class="error"><strong>Format problems (block preview and publication):</strong><ul>@foreach($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul></div>@elseif(trim(strip_tags($selected->body)) !== '')<p><a href="/templates/{{ $template->id }}/revisions/{{ $selected->revision }}/preview" target="_blank" rel="noopener">Preview PDF with sample values</a></p>@endif
@if($selected->status==='draft')
<form method="post" action="/templates/{{ $template->id }}/revisions/{{ $selected->revision }}">@csrf
<label>Format body (HTML subset: p, br, strong, em, u, h2, h3, ul, ol, li, blockquote). Placeholders: <code>@{{key}}</code>; repeating sections <code>@{{#group}} … @{{sub}} … @{{/group}}</code> with <code>@{{@number}}</code>.<textarea name="body" rows="14">{{ old('body', $selected->body) }}</textarea></label>
<label>Fields (JSON list: key, label, type text|textarea|date|number|select|repeat, required, options, min, fields)<textarea name="fields" rows="10" spellcheck="false">{{ old('fields', json_encode(json_decode($selected->fields), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea></label>
<label>Sample values (JSON object, used only for previews)<textarea name="sample_values" rows="6" spellcheck="false">{{ old('sample_values', json_encode(json_decode($selected->sample_values ?? '{}'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea></label>
<label>Required attachments (one per line)<textarea name="attachments" rows="3">{{ old('attachments', implode("\n", json_decode($selected->attachments, true) ?: [])) }}</textarea></label>
<label>Usage guidance<textarea name="usage_guidance" rows="3">{{ old('usage_guidance', $selected->usage_guidance) }}</textarea></label>
<button>Save draft revision</button></form>
<h3>Publish this revision</h3>
<form method="post" action="/templates/{{ $template->id }}/revisions/{{ $selected->revision }}/publish">@csrf
@if($template->is_sample)<p class="hint">Synthetic samples publish without a legal review record and remain watermarked. @unless($samplesAllowed)<strong>Not allowed in this environment.</strong>@endunless</p>
@else<div class="grid-2"><label>Legal reviewer name<input name="reviewer_name" required maxlength="150" value="{{ old('reviewer_name') }}"></label><label>Review date<input type="date" name="review_date" required value="{{ old('review_date') }}"></label></div>
<label>Review evidence (reference to the written approval)<textarea name="review_evidence" required maxlength="5000">{{ old('review_evidence') }}</textarea></label>@endif
<label><span><input type="checkbox" name="confirm_publish" value="1" required> I confirm this revision becomes the version offered for new drafts and cannot be edited after publication.</span></label><button>Publish</button></form>
@else
<p class="hint">This revision is {{ $selected->status }} and cannot be edited.</p>
<details><summary>Format body</summary><pre class="prewrap">{{ $selected->body }}</pre></details>
<details><summary>Fields</summary><pre>{{ json_encode(json_decode($selected->fields), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details>
@if($selected->usage_guidance)<p><strong>Usage guidance:</strong> {{ $selected->usage_guidance }}</p>@endif
@endif
</section>@endif
@if($template->status==='active')<section class="card"><h3>Details</h3><form method="post" action="/templates/{{ $template->id }}">@csrf @include('templates.meta', ['template' => $template])<button>Save details</button></form>
<form method="post" action="/templates/{{ $template->id }}/retire">@csrf<label><span><input type="checkbox" name="confirm_retire" value="1" required> Retire this template (no longer offered for new drafts)</span></label><button class="secondary">Retire template</button></form></section>@endif
@endsection
