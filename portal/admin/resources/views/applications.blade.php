@extends('platform::layout')
@section('content')
<h2>Lawyer review queue</h2><p class="muted">Review professional credentials, including invited junior lawyers.</p><form method="get" class="actions"><input name="q" placeholder="Name, ID or city" value="{{ request('q') }}"><select name="status"><option value="">All states</option>@foreach(['submitted','more_information','approved','rejected'] as $state)<option @selected(request('status')===$state)>{{ $state }}</option>@endforeach</select><button>Filter</button></form>
@forelse($applications as $application)<article class="card"><h3>{{ $application->name }}</h3><p>{{ $application->practice_name }} · {{ $application->city }}</p><span class="badge">{{ str_replace('_',' ',$application->status) }}</span><p><a href="/applications/{{ $application->id }}">Open application →</a></p></article>@empty<div class="card">No applications submitted yet.</div>@endforelse
@include('platform::partials.pager', ['pager' => $applications])
@endsection
