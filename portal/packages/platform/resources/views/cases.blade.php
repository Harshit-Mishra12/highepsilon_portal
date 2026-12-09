@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')<h2>Cases</h2>
<form method="get" class="card"><label>Search reference or title<input name="q" value="{{ request('q') }}"></label><label>Status<select name="status"><option value="">All</option>@foreach(['active','inactive','closed'] as $status)<option @selected(request('status')===$status)>{{ $status }}</option>@endforeach</select></label><button>Filter cases</button></form>
@forelse($cases as $case)<article class="card"><span class="badge">{{ $case->status }}</span><h3><a href="/practices/{{ $practice }}/cases/{{ $case->id }}">{{ $case->reference }} — {{ $case->title }}</a></h3><p>{{ $case->court }} · next date {{ $case->next_date ?? 'not set' }}</p></article>@empty<p>No cases match your permitted scope.</p>@endforelse
@include('platform::partials.pager', ['pager' => $cases])
@if($member->role === 'firm_administrator')<div class="card"><h3>Create case</h3><form method="post">@csrf<label>Client<select name="practice_client_id" required>@foreach($clients as $client)<option value="{{ $client->id }}">{{ $client->name }}</option>@endforeach</select></label>
@foreach(['reference'=>'Case reference / number','title'=>'Case title','case_type'=>'Case type','court'=>'Court'] as $field=>$label)<label>{{ $label }}<input name="{{ $field }}" required value="{{ old($field) }}"></label>@endforeach
<label>Parties<textarea name="parties" required>{{ old('parties') }}</textarea></label><label>Status<select name="status">@foreach(['active','inactive','closed'] as $status)<option>{{ $status }}</option>@endforeach</select></label><label>Next date<input type="date" name="next_date"></label><label>Private lawyer notes<textarea name="private_notes"></textarea></label><button>Create case</button></form></div>@endif
@endsection
