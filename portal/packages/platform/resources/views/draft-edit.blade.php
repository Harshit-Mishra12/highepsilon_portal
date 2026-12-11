@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
@php($tz = config('workspace.display_timezone'))
@php($base = "/practices/$practice/drafts/{$draft->id}")
@php($rev = $revision->revision)
@php($canShare = \HighEpsilon\Platform\Support\PracticeAccess::allows($member, 'share'))
<h2>{{ $revision->title }}</h2>
<p class="muted">{{ \HighEpsilon\Platform\Http\Controllers\DraftController::KINDS[$draft->kind] ?? $draft->kind }} · viewing revision {{ $rev }} of {{ $draft->current_revision }} @if($draft->legal_case_id)· <a href="/practices/{{ $practice }}/cases/{{ $draft->legal_case_id }}">open case</a>@endif @if($template)· format "{{ $template->template_title }}" r{{ $template->revision }}@endif</p>
@if($template?->is_sample)<div class="notice error">SYNTHETIC SAMPLE FORMAT — not legally reviewed. For local testing only; outputs are watermarked.</div>@endif
@if($template?->usage_guidance)<details class="card"><summary>Format usage guidance</summary><p class="prewrap">{{ $template->usage_guidance }}</p>@if($template->attachments)<p><strong>Supporting attachments expected:</strong> {{ implode(', ', $template->attachments) }}</p>@endif</details>@endif
@if($newer)<div class="notice">A newer approved revision of this format exists. <form method="post" action="{{ $base }}/migrate" style="display:inline">@csrf<button class="link">Copy my values to a new draft on the current format</button></form> (this draft stays unchanged).</div>@endif
@isset($conflict)<div class="notice error" role="alert"><strong>Not saved — this draft changed.</strong> Revision {{ $draft->current_revision }} was saved by someone else while you were editing. Nothing was overwritten. You can reload the latest revision, or keep your work as a separate new draft.
<form method="post" action="{{ $base }}/fork">@csrf<input type="hidden" name="title" value="{{ $conflict['title'] }}"><input type="hidden" name="body" value="{{ $conflict['body'] }}"><input type="hidden" name="private_notes" value="{{ $conflict['private_notes'] ?? '' }}"><input type="hidden" name="base_revision" value="{{ $draft->current_revision }}"><input type="hidden" name="change_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">@foreach(\Illuminate\Support\Arr::dot($conflict['values']) as $key => $value)<input type="hidden" name="values[{{ str_replace('.', '][', $key) }}]" value="{{ $value }}">@endforeach<button>Save my version as a new draft</button></form></div>@endisset
<div class="actions">@foreach($revisions as $item)<a href="{{ $base }}?revision={{ $item->revision }}" @if($item->revision === $rev) aria-current="page" @endif>r{{ $item->revision }}</a>@endforeach</div>
@if($fieldProblems)@php($fieldKeys = array_column($template->fields, 'key'))
<div class="notice error" id="missing-details"><strong>The final PDF cannot be produced yet. Still needed ({{ count($fieldProblems) }}):</strong>
<ul>@foreach($fieldProblems as $key => $problem)<li>@if($current && in_array(explode('.', $key)[0], $fieldKeys, true))<a href="#f-{{ str_replace('.', '-', $key) }}">{{ $problem }}</a>@else{{ $problem }}@endif</li>@endforeach</ul>
@if($current)Fill in the fields marked in red below, then press “Save as new revision”.@else Open the latest revision to fill these in.@endif</div>@endif

@if($current)
<form method="post" action="{{ $base }}" class="card" id="draft-form">@csrf
<input type="hidden" name="base_revision" value="{{ $rev }}"><input type="hidden" name="change_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label>Title<input name="title" value="{{ $revision->title }}" required maxlength="200"></label>
@if($template)<fieldset><legend>Format details</legend>
@foreach($template->fields as $field)
@if($field['type'] === 'repeat')
@php($rows = $values[$field['key']] ?? [])
@php($count = max(count($rows) + 1, (int) ($field['min'] ?? 1)))
<fieldset class="repeat" id="f-{{ $field['key'] }}"><legend>{{ $field['label'] }} @if(!empty($field['min']))<span class="hint">(at least {{ $field['min'] }})</span>@endif</legend>
@isset($fieldProblems[$field['key']])<span class="field-problem">{{ $fieldProblems[$field['key']] }}</span>@endisset
@for($i = 0; $i < $count; $i++)<div class="row-block"><p class="hint">{{ $field['label'] }} #{{ $i + 1 }}</p>@foreach($field['fields'] as $sub)@include('platform::partials.field', ['field' => $sub, 'name' => "values[{$field['key']}][$i][{$sub['key']}]", 'value' => $rows[$i][$sub['key']] ?? '', 'anchor' => "f-{$field['key']}-$i-{$sub['key']}", 'fieldProblem' => $fieldProblems["{$field['key']}.$i.{$sub['key']}"] ?? null])@endforeach</div>@endfor
<p class="hint">Save to add another empty row.</p></fieldset>
@else @include('platform::partials.field', ['field' => $field, 'name' => "values[{$field['key']}]", 'value' => $values[$field['key']] ?? '', 'anchor' => "f-{$field['key']}", 'fieldProblem' => $fieldProblems[$field['key']] ?? null])@endif
@endforeach</fieldset>@endif
@if($draft->kind !== 'deed')
<label for="editor">Printable text</label>
<div class="editor-toolbar" role="toolbar" aria-label="Formatting" hidden><button type="button" data-cmd="bold"><strong>B</strong></button><button type="button" data-cmd="italic"><em>I</em></button><button type="button" data-cmd="underline"><u>U</u></button><button type="button" data-block="h2">Heading</button><button type="button" data-block="p">Paragraph</button><button type="button" data-cmd="insertUnorderedList">• List</button><button type="button" data-cmd="insertOrderedList">1. List</button></div>
<div id="editor" class="editor" contenteditable="true" hidden data-dictation-target>{!! $revision->body !!}</div>
<textarea name="body" id="body-source" rows="16">{{ $revision->body }}</textarea>
@if($template)<p class="hint">Placeholders like <code>@{{ field_key }}</code> are filled from the format details above when the PDF is produced.</p>@endif
@else<p class="hint">Deed text comes from the approved format and cannot be edited here; correct the details above instead.</p>@endif
<section class="card dictation" id="dictation" hidden><h3>Dictation</h3><p class="hint" id="dictation-support"></p>
<label>Language<select id="dictation-lang"><option value="en-IN">English (India)</option><option value="hi-IN">Hindi</option><option value="hi-IN" data-mode="hinglish">Hinglish (mixed Hindi/English — tested mode, not guaranteed)</option></select></label>
<label><span><input type="checkbox" id="dictation-consent"> I understand that my browser or phone sends my speech to its own speech service, which may need the internet. HighEpsilon does not receive or keep the audio.</span></label>
<div class="actions"><button type="button" id="dictation-start">Start dictation</button><button type="button" id="dictation-stop" class="secondary" disabled>Stop</button><span id="dictation-state" aria-live="polite"></span></div>
<label>Transcript (review and correct before inserting)<textarea id="dictation-text" rows="4"></textarea></label>
<button type="button" id="dictation-insert" class="secondary">Insert into the last selected field</button>
<p class="hint">Speech is processed by your browser or operating system speech service and may need a network connection. HighEpsilon does not store the audio. Typed text is never lost if recognition fails.</p></section>
<label>Private preparation notes (never printed or shared)<textarea name="private_notes" rows="4">{{ $revision->private_notes }}</textarea></label>
<button>Save as new revision</button></form>
@else
<div class="card"><h3>Revision {{ $rev }} (read only)</h3><p class="hint">Older revisions are kept unchanged. Open the latest revision to edit.</p>@if($revision->private_notes)<p><strong>Private notes:</strong></p><p class="prewrap">{{ $revision->private_notes }}</p>@endif</div>
@endif

<div class="card"><h3>Revision {{ $rev }} — review, signature and output</h3>
<p><a href="{{ $base }}/revisions/{{ $rev }}/preview" target="_blank" rel="noopener">Open canonical PDF preview</a> · <a href="{{ $base }}/revisions/{{ $rev }}/pages">Check page count</a> <span class="hint">(watermarked; the same layout and page count are used for signatures and final output)</span></p>
<p><strong>Confirmations for this revision:</strong> @forelse($confirmations as $item){{ str_replace('_',' ',$item->kind) }} by {{ $item->name }} ({{ \Illuminate\Support\Carbon::parse($item->created_at)->timezone($tz)->format('d M H:i') }} IST)@if(!$loop->last); @endif @empty none @endforelse</p>
@if($requests->isNotEmpty())<p><strong>Client requests:</strong> @foreach($requests as $item){{ $item->status }}@if($item->response_note) — “{{ $item->response_note }}”@endif @endforeach</p>@endif
@if(auth()->user()->account_type === 'lawyer' && !$confirmations->where('kind','lawyer_review')->where('user_id',auth()->id())->count())<form method="post" action="{{ $base }}/revisions/{{ $rev }}/review">@csrf<label><span><input type="checkbox" name="confirm_review" value="1" required> I have reviewed revision {{ $rev }} as the preparing lawyer.</span></label><label>Review note (optional)<input name="note" maxlength="2000"></label><button class="secondary">Record lawyer review</button></form>@endif
@if($current && $canShare && $client)<form method="post" action="{{ $base }}/revisions/{{ $rev }}/request-confirmation">@csrf @if($client->portal_user_id)<label><span><input type="checkbox" name="confirm_recipient" value="1" required> Ask {{ $client->name }} (confirmed linked account) to review and confirm this revision's details.</span></label><button class="secondary">Request Client confirmation</button>@else<p class="hint">The case Client has no confirmed linked account, so in-platform confirmation is unavailable.</p>@endif</form>@endif
{{-- $signatures is newest first: the latest confirmed placement is used unless the lawyer picks otherwise. --}}
@php($placed = $signatures->first())
@php($signedPages = fn ($signature) => implode(', ', array_column(json_decode($signature->placements, true), 'page')))
@if($placed)<div class="notice success">✓ Your signature is placed on page {{ $signedPages($placed) }} of this revision. The final PDF will include it.</div>@endif
<p><a href="{{ $base }}/revisions/{{ $rev }}/sign">{{ $placed ? 'Change where my signature goes' : 'Place my Signature Image on this revision' }} →</a></p>
@if($draft->kind === 'deed')
@php($waiting = array_filter([
    $confirmations->where('kind', 'lawyer_review')->count() ? null : 'Your lawyer review: tick the review box above and press “Record lawyer review”.',
    $confirmations->where('kind', 'client_confirmation')->count() ? null : ($client?->portal_user_id
        ? 'Your Client’s confirmation: press “Request Client confirmation” above, then wait for them to confirm.'
        : 'Your Client’s confirmation: first link the Client’s account (under Clients), then request confirmation.'),
]))
@if($waiting)<div class="notice error" id="deed-waiting"><strong>This is a deed. Before the final PDF it still needs:</strong><ul>@foreach($waiting as $item)<li>{{ $item }}</li>@endforeach</ul></div>@endif
@endif
@if($problems)<div class="notice error"><strong>The final PDF cannot be produced yet.</strong> {{ implode(' ', $problems) }} @if($current)Fill these in under “Format details” and press “Save as new revision”.@else Open the latest revision to fill these in.@endif</div>@endif
<form method="post" action="{{ $base }}/revisions/{{ $rev }}/finalise">@csrf<label>Signature<select name="signature_application_id">@foreach($signatures as $signature)<option value="{{ $signature->id }}" @selected($loop->first)>With my signature on page {{ $signedPages($signature) }}, placed {{ \Illuminate\Support\Carbon::parse($signature->consented_at, 'UTC')->timezone($tz)->format('d M H:i') }} IST</option>@endforeach<option value="">Without signature image</option></select></label><button>Produce final PDF</button>
<p class="hint">Requires a current practice plan for included exports. @if($draft->kind==='deed')Deeds also need your review and the Client confirmation of this exact revision.@endif</p></form></div>

<div class="card"><h3>Final outputs</h3>@forelse($outputs as $output)@php($outRev = $revisionIds->search($output->draft_revision_id))<p>Revision {{ $outRev }} · {{ $output->page_count }} pages · {{ $output->signature_application_id ? 'with Signature Image' : 'unsigned' }} · {{ \Illuminate\Support\Carbon::parse($output->created_at)->timezone($tz)->format('d M Y H:i') }} IST · <a href="{{ $base }}/outputs/{{ $output->id }}" target="_blank" rel="noopener">View / print</a> · <a href="{{ $base }}/outputs/{{ $output->id }}?download=1">Download</a></p>@if($draft->legal_case_id)<form method="post" action="{{ $base }}/outputs/{{ $output->id }}/case-file">@csrf<button class="secondary">Add to case files</button></form>@endif @empty<p>No final output yet.</p>@endforelse</div>
<script src="{{ asset('js/editor.js') }}" defer></script>
@endsection
