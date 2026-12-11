@extends('platform::layout')
@section('content')
<h2>Reconciliation</h2>
@if($simulated)<div class="notice">PAYMENT SIMULATOR is active — records here are simulated.</div>@endif
<div class="notice {{ $problems === 0 ? 'success' : 'error' }}" data-testid="recon-summary">{{ $problems === 0 ? 'All internal checks agree.' : $problems.' record(s) need attention.' }}</div>
<p class="hint">These checks compare the platform's own records with each other. They do not compare with the bank: that needs the settlement statement format from the payment provider, which has not been supplied. A clean result is not proof that the bank agrees.</p>
@foreach($report as $r)
@php($shown = count($r['items']))
<section class="card"><h3>{{ $r['check'] }} <span class="badge">{{ $r['count'] === 0 ? 'OK' : strtoupper($r['severity']) }}</span></h3>
@if($r['count'] > 0)
<p>{{ $r['count'] }} found{{ $r['count'] > $shown ? ', first '.$shown.' shown' : '' }}:</p>
@foreach($r['items'] as $item)<p class="hint">{{ $item }}</p>@endforeach
@endif
</section>
@endforeach
@endsection
