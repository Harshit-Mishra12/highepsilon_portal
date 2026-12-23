@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
@php($base = "/my-documents/{$draft->id}")
@php($rev = $revision->revision)
@php($money = fn ($minor) => 'INR '.\HighEpsilon\Platform\Support\Money::format($minor))
@php($ready = $outputs->firstWhere('revision', $rev))
<p><a href="/my-documents">← My documents</a></p>
<h2>{{ $revision->title }}</h2>
<p class="muted">Version {{ $rev }}@if($template) · format "{{ $template->template_title }}"@endif</p>
@if($template?->is_sample)<div class="notice error">SYNTHETIC SAMPLE FORMAT — not legally reviewed. For local testing only; outputs are watermarked.</div>@endif
@if($template?->usage_guidance || $template?->attachments)<details class="card"><summary>How to use this format</summary><p class="prewrap">{{ $template->usage_guidance }}</p>@if($template->attachments)<p><strong>Supporting documents to keep ready:</strong> {{ implode(', ', $template->attachments) }}. You can store copies under <a href="/files">Files</a>.</p>@endif</details>@endif
@if($fieldProblems)@php($fieldKeys = array_column($template->fields, 'key'))
<div class="notice error" id="missing-details"><strong>Still needed before the final PDF ({{ count($fieldProblems) }}):</strong>
<ul>@foreach($fieldProblems as $key => $problem)<li>@if(in_array(explode('.', $key)[0], $fieldKeys, true))<a href="#f-{{ str_replace('.', '-', $key) }}">{{ $problem }}</a>@else{{ $problem }}@endif</li>@endforeach</ul></div>@endif

<form method="post" action="{{ $base }}" class="card" id="draft-form">@csrf
<h3>1. Fill in your details</h3>
<input type="hidden" name="base_revision" value="{{ $rev }}"><input type="hidden" name="change_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label>Title<input name="title" value="{{ $revision->title }}" required maxlength="200" data-dictation-target></label>
@if($template)
@foreach($template->fields as $field)
@if($field['type'] === 'repeat')
@php($rows = $values[$field['key']] ?? [])
@php($count = max(count($rows) + 1, (int) ($field['min'] ?? 1)))
<fieldset class="repeat" id="f-{{ $field['key'] }}"><legend>{{ $field['label'] }} @if(!empty($field['min']))<span class="hint">(at least {{ $field['min'] }})</span>@endif</legend>
@isset($fieldProblems[$field['key']])<span class="field-problem">{{ $fieldProblems[$field['key']] }}</span>@endisset
@for($i = 0; $i < $count; $i++)<div class="row-block"><p class="hint">{{ $field['label'] }} #{{ $i + 1 }}</p>@foreach($field['fields'] as $sub)@include('platform::partials.field', ['field' => $sub, 'name' => "values[{$field['key']}][$i][{$sub['key']}]", 'value' => $rows[$i][$sub['key']] ?? '', 'anchor' => "f-{$field['key']}-$i-{$sub['key']}", 'fieldProblem' => $fieldProblems["{$field['key']}.$i.{$sub['key']}"] ?? null])@endforeach</div>@endfor
<p class="hint">Save to add another empty row.</p></fieldset>
@else @include('platform::partials.field', ['field' => $field, 'name' => "values[{$field['key']}]", 'value' => $values[$field['key']] ?? '', 'anchor' => "f-{$field['key']}", 'fieldProblem' => $fieldProblems[$field['key']] ?? null])@endif
@endforeach
@else
<label for="editor">Your application</label>
<div class="editor-toolbar" role="toolbar" aria-label="Formatting" hidden><button type="button" data-cmd="bold"><strong>B</strong></button><button type="button" data-cmd="italic"><em>I</em></button><button type="button" data-cmd="underline"><u>U</u></button><button type="button" data-block="h2">Heading</button><button type="button" data-block="p">Paragraph</button><button type="button" data-cmd="insertUnorderedList">• List</button><button type="button" data-cmd="insertOrderedList">1. List</button></div>
<div id="editor" class="editor" contenteditable="true" hidden data-dictation-target>{!! $revision->body !!}</div>
<textarea name="body" id="body-source" rows="16">{{ $revision->body }}</textarea>
@endif
@include('platform::partials.dictation')
<button>Save</button></form>

<section class="card"><h3>2. Check the preview</h3>
@if($fieldProblems || $empty)<p class="hint">{{ $empty ? 'Write your application and save it first.' : 'Fill in the missing details and save. You can still open a preview of what you have.' }}</p>@endif
<p><a href="{{ $base }}/revisions/{{ $rev }}/preview" target="_blank" rel="noopener">Open PDF preview</a> <span class="hint">(free, watermarked, shows your last saved version)</span></p></section>

<section class="card" id="final"><h3>3. Get your final PDF</h3>
@if($ready)<p class="notice success">✓ Your final PDF is ready. <a href="{{ $base }}/outputs/{{ $ready->id }}" target="_blank" rel="noopener">View / print</a> · <a href="{{ $base }}/outputs/{{ $ready->id }}?download=1">Download</a></p>
@elseif($fieldProblems || $empty)<p class="hint">Available once your application is complete.</p>
@else
@if($quote && $quote['base_minor'] > 0)<table><tbody><tr><td>Pages</td><td>{{ $pages }}</td></tr><tr><td>Rate per page</td><td>{{ $money($quote['rate_minor']) }}</td></tr><tr><td>Tax</td><td>{{ $money($tax) }}</td></tr><tr><th>Total</th><th>{{ $money($quote['base_minor'] + $tax) }}</th></tr></tbody></table>
<p><strong>Payment:</strong> {{ $paid ? 'Paid' : 'Not paid yet' }}</p>@else<p>{{ $pages }} page(s). There is no charge.</p>@endif
<form method="post" action="{{ $base }}/revisions/{{ $rev }}/finalise">@csrf<button>{{ $quote && $quote['base_minor'] > 0 && ! $paid ? 'Pay and finalise' : 'Produce final PDF' }}</button></form>
@endif</section>

@if($outputs->isNotEmpty())<section class="card"><h3>Your PDFs</h3>@foreach($outputs as $output)<p>Version {{ $output->revision }} · {{ $output->page_count }} pages · {{ \Illuminate\Support\Carbon::parse($output->created_at, 'UTC')->timezone($tz)->format('d M Y H:i') }} IST · <a href="{{ $base }}/outputs/{{ $output->id }}" target="_blank" rel="noopener">View / print</a> · <a href="{{ $base }}/outputs/{{ $output->id }}?download=1">Download</a></p>@endforeach
<p class="hint">A PDF you already have stays available. If you change the text, the new version is priced again.</p></section>@endif
<script src="{{ asset('js/editor.js') }}" defer></script>
@endsection
