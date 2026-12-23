@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<h2>Start a draft</h2>
@if($templates->isEmpty())<div class="notice">No approved formats are published yet. You can still start a blank custom draft. Formats are added by the platform administrator after legal review.</div>@endif
<form method="post" action="/practices/{{ $practice }}/drafts" class="card compact-form">@csrf
<div class="grid-2"><label>Draft type<select name="kind" id="kind">@foreach($kinds as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<label>Approved format<select name="template_revision_id" id="template"><option value="">— none (blank custom draft) —</option>@foreach($templates as $template)<option value="{{ $template->id }}" data-kind="{{ $template->category }}">{{ $template->title }} · {{ $template->state }}{{ $template->district ? ', '.$template->district : '' }} · r{{ $template->revision }}{{ $template->is_sample ? ' · SYNTHETIC SAMPLE' : '' }}</option>@endforeach</select></label></div>
<div class="grid-2"><label>Case @if($cases->isEmpty())<span class="hint">(no accessible open cases)</span>@endif<select name="legal_case_id"><option value="">— not linked to a case —</option>@foreach($cases as $case)<option value="{{ $case->id }}" @selected($selectedCase === $case->id)>{{ $case->reference }} — {{ $case->title }}</option>@endforeach</select></label>
<label>Draft title<input name="title" required maxlength="200"></label></div>
<p class="hint">Selected case details (title, reference, court, parties, client name) are copied once into matching format fields. Deeds must be linked to a case so the Client can confirm details.</p>
<div class="actions"><button>Create draft</button></div></form>
<script>
(function(){var kind=document.getElementById('kind'),tpl=document.getElementById('template');function sync(){for(var i=0;i<tpl.options.length;i++){var o=tpl.options[i];if(!o.dataset.kind)continue;o.hidden=o.dataset.kind!==kind.value;}if(tpl.selectedOptions[0]&&tpl.selectedOptions[0].hidden)tpl.value='';}kind.addEventListener('change',sync);sync();})();
</script>
@endsection
