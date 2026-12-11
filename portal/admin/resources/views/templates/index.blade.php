@extends('platform::layout')
@section('content')
<h2>Document formats</h2>
<p class="muted">Only published revisions are offered to Lawyers. Publication of a real format needs a recorded legal review. Synthetic samples are watermarked and never count as legally reviewed.</p>
<section class="card"><h3>Catalogue coverage</h3>
@if($coverage->isEmpty())<p class="hint">No formats are in the catalogue. Load the supplied inventory with <code>php artisan platform:import-formats file.json --as=admin@example</code>; entries arrive as unreviewed drafts.</p>
@else<table><thead><tr><th>Category</th><th>State</th><th>Department</th><th>Formats</th><th>Reviewed &amp; published</th><th>Synthetic samples</th><th>Published without review evidence</th></tr></thead><tbody>
@foreach($coverage as $row)<tr><td>{{ \HighEpsilon\Platform\Documents\Templates::CATEGORIES[$row->category] ?? $row->category }}</td><td>{{ $row->state }}</td><td>{{ $row->department }}</td><td>{{ $row->formats }}</td><td>{{ $row->reviewed }}</td><td>{{ $row->samples }}</td><td>{{ $row->missing_evidence }}</td></tr>@endforeach</tbody></table>
<p class="hint">Only formats that are published, not synthetic samples, count as reviewed. The real format inventory has not been supplied by the owner yet.</p>@endif</section>
<form method="get" class="actions"><select name="category"><option value="">All categories</option>@foreach(\HighEpsilon\Platform\Documents\Templates::CATEGORIES as $key=>$label)<option value="{{ $key }}" @selected(($filters['category'] ?? '')===$key)>{{ $label }}</option>@endforeach</select><select name="status"><option value="active">Active</option><option value="retired" @selected(($filters['status'] ?? '')==='retired')>Retired</option></select><button>Filter</button></form>
@forelse($templates as $template)<article class="card"><h3>{{ $template->title }} @if($template->is_sample)<span class="badge">SYNTHETIC SAMPLE</span>@endif</h3>
<p>{{ \HighEpsilon\Platform\Documents\Templates::CATEGORIES[$template->category] ?? $template->category }} · {{ $template->state }}@if($template->district) / {{ $template->district }}@endif · for {{ \HighEpsilon\Platform\Documents\Templates::AUDIENCES[$template->audience] ?? $template->audience }}</p>
<p>Latest revision {{ $latest[$template->id]->latest ?? '—' }} · published {{ $latest[$template->id]->published ?? 'none' }}</p><p><a href="/templates/{{ $template->id }}">Open →</a></p></article>
@empty<div class="card">No templates in this view.</div>@endforelse
@include('platform::partials.pager', ['pager' => $templates])
<section class="card"><h3>New template</h3><form method="post" action="/templates">@csrf @include('templates.meta', ['template' => null])
@if($samplesAllowed)<label><span><input type="checkbox" name="is_sample" value="1"> Synthetic sample (local/testing only; watermarked; never legally reviewed)</span></label>@endif<button>Create template</button></form></section>
@endsection
