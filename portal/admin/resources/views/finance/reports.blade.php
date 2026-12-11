@extends('platform::layout')
@section('content')
<h2>Reports</h2>
<p class="muted">CSV exports. Each download is recorded in the audit log. Files hold personal and financial data: store them securely and delete them when no longer needed. Money is in INR; times are UTC.</p>
<form method="get" class="actions" id="range"><label>From<input type="date" name="from"></label><label>To<input type="date" name="to"></label></form>
@foreach($reports as $key => $label)<section class="card"><h3>{{ $label }}</h3><a class="button" href="/reports/{{ $key }}.csv" data-report="{{ $key }}" onclick="var f=document.getElementById('range');var q=new URLSearchParams(new FormData(f));this.href='/reports/{{ $key }}.csv?'+q.toString();">Download CSV</a></section>@endforeach
@endsection
