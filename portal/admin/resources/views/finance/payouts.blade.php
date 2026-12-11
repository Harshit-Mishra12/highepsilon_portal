@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Payouts</h2>
@if($simulated)<div class="notice">PAYMENT SIMULATOR is active — no real money moves.</div>@endif
<p class="muted">Unknown outcomes keep the amount reserved until you confirm what the provider did. A failed payout returns the money to the lawyer's available balance; retry sends it again. A hold stops a lawyer from withdrawing.</p>
@if($holds->isNotEmpty())<section class="card"><h3>Withdrawals on hold</h3>@foreach($holds as $h)<form method="post" action="/payout-holds/{{ $h->user_id }}/release" class="actions">@csrf<span>{{ $h->name }} ({{ $h->email }}) — {{ $h->reason }}</span><button class="secondary">Release hold</button></form>@endforeach</section>@endif
<form method="get" class="actions"><select name="status"><option value="">Any status</option>@foreach(['unknown','failed','requested','paid'] as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach</select><button>Filter</button></form>
<table><thead><tr><th>#</th><th>Lawyer</th><th>Amount</th><th>Status</th><th>Provider ref</th><th>Created (IST)</th><th>Action</th></tr></thead><tbody>
@forelse($payouts as $p)<tr><td>{{ $p->id }}</td><td>{{ $p->name }}@if($p->hold_reason) <span class="badge">ON HOLD</span>@endif</td><td>INR {{ \HighEpsilon\Platform\Support\Money::format($p->amount_minor) }}</td><td>{{ $p->status }}@if($p->resolution_note) <span class="hint">· {{ $p->resolution_note }}</span>@endif</td><td>{{ $p->provider_ref ?? '—' }}</td><td>{{ \Illuminate\Support\Carbon::parse($p->created_at, 'UTC')->timezone($tz)->format('d M Y H:i') }}</td>
<td>@if($p->status === 'unknown')<form method="post" action="/payouts/{{ $p->id }}/reconcile" class="actions">@csrf<input name="note" placeholder="Evidence or reference" maxlength="300"><button name="outcome" value="paid">Provider confirms paid</button><button name="outcome" value="failed" class="secondary">Provider confirms failed</button></form>
@elseif($p->status === 'failed')<form method="post" action="/payouts/{{ $p->id }}/retry" class="actions">@csrf<button>Retry payout</button></form>@endif
@if(! $p->hold_reason && $p->status !== 'paid')<form method="post" action="/payout-holds/{{ $p->user_id }}" class="actions">@csrf<input name="reason" placeholder="Reason for hold" required minlength="5" maxlength="300"><button class="secondary">Hold lawyer's payouts</button></form>@endif</td></tr>@empty<tr><td colspan="7">No payouts match.</td></tr>@endforelse</tbody></table>@include('platform::partials.pager', ['pager' => $payouts])
@endsection
