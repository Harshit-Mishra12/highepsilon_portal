@extends('platform::layout')
@section('content')
<h2>Find a lawyer</h2><p class="muted">Browsing is free. Profiles show administrator-approved fields the lawyer consented to publish. Experience is self-declared.</p>
<form method="get" class="card"><div class="grid-2">@foreach(['city'=>'City','district'=>'District','area'=>'Legal area','language'=>'Language','court'=>'Court level'] as $key=>$label)<label>{{ $label }}<input name="{{ $key }}" value="{{ $filters[$key] ?? '' }}"></label>@endforeach<label>Mode<select name="mode"><option value="">Any</option>@foreach($modes as $key=>$label)<option value="{{ $key }}" @selected(($filters['mode'] ?? '')===$key)>{{ $label }}</option>@endforeach</select></label></div><button>Search</button></form>
@forelse($profiles as $profile)<article class="card"><h3>{{ $profile['display_name'] }}</h3><p>{{ $profile['city'] }}, {{ $profile['district'] }} · {{ implode(', ', $profile['legal_areas']) }}</p><p>Languages: {{ implode(', ', $profile['languages']) }} · {{ $profile['experience_years'] }} years (self-declared)</p><p><a href="/lawyers/{{ $profile['public_id'] }}">View profile →</a></p></article>@empty<div class="card">No published profiles match these filters.</div>@endforelse
@include('platform::partials.pager', ['pager' => $profiles])
@endsection
