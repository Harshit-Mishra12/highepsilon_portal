@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<div class="dash-head">
  <div><h2>Cases</h2><p class="dash-sub">Permitted matters inside this practice</p></div>
  <span class="id-pill">{{ $cases->total() }} {{ $cases->total() === 1 ? 'case' : 'cases' }}</span>
</div>

<form method="get" class="card filter-card"><div class="filter-grid">
  <label>Search reference or title<input name="q" value="{{ request('q') }}"></label>
  <label>Status<select name="status"><option value="">All</option>@foreach(['active','inactive','closed'] as $status)<option @selected(request('status')===$status)>{{ $status }}</option>@endforeach</select></label>
  <div class="filter-actions"><button class="small">Filter cases</button>@if(request('q') || request('status'))<a href="/practices/{{ $practice }}/cases">Clear</a>@endif</div>
</div></form>

@if($cases->isEmpty())
  <div class="card compact-card"><p class="muted" style="margin:0">No cases match your permitted scope.</p></div>
@else
  <div class="lawyer-grid">
    @foreach($cases as $case)
      <article class="card lawyer-card">
        <div class="lawyer-card-head">
          <div class="lawyer-card-title">
            <h3><a href="/practices/{{ $practice }}/cases/{{ $case->id }}">{{ $case->reference }} — {{ $case->title }}</a></h3>
            <p>{{ $case->court }}</p>
          </div>
          <span class="badge">{{ $case->status }}</span>
        </div>
        <div class="lawyer-card-foot">
          <span class="hint">Next date: {{ $case->next_date ?? 'not set' }}</span>
          <a class="button secondary small" href="/practices/{{ $practice }}/cases/{{ $case->id }}">Open case →</a>
        </div>
      </article>
    @endforeach
  </div>
@endif
@include('platform::partials.pager', ['pager' => $cases])

@if($member->role === 'firm_administrator')
<section class="card compact-card">
  <h3>Create case</h3>
  <form method="post" class="compact-form">@csrf
    <div class="grid-2">
      <label>Client<select name="practice_client_id" required>@foreach($clients as $client)<option value="{{ $client->id }}">{{ $client->name }}</option>@endforeach</select></label>
      <label>Case reference / number<input name="reference" required value="{{ old('reference') }}"></label>
      <label>Case title<input name="title" required value="{{ old('title') }}"></label>
      <label>Case type<input name="case_type" required value="{{ old('case_type') }}"></label>
      <label>Court<input name="court" required value="{{ old('court') }}"></label>
      <label>Status<select name="status">@foreach(['active','inactive','closed'] as $status)<option>{{ $status }}</option>@endforeach</select></label>
      <label>Next date<input type="date" name="next_date"></label>
    </div>
    <div class="grid-2">
      <label>Parties<textarea name="parties" rows="2" required>{{ old('parties') }}</textarea></label>
      <label>Private lawyer notes<textarea name="private_notes" rows="2"></textarea></label>
    </div>
    <div class="actions"><button class="small">Create case</button></div>
  </form>
</section>
@endif
@endsection
