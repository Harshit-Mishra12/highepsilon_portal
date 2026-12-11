@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Refunds</h2>
@if($simulated)<div class="notice">PAYMENT SIMULATOR is active — no real money moves.</div>@endif
<p class="muted">Approval and sending to the provider are separate steps. {{ $counts['requested'] ?? 0 }} awaiting approval · {{ $counts['approved'] ?? 0 }} approved, not yet sent · {{ $counts['processed'] ?? 0 }} processed · {{ $counts['rejected'] ?? 0 }} rejected.</p>
<form method="get" class="actions"><select name="status"><option value="">Any status</option>@foreach(['requested','approved','processed','rejected'] as $s)<option @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach</select><button>Filter</button></form>
<table><thead><tr><th>Order</th><th>Payer</th><th>Amount</th><th>Reason</th><th>Status</th><th>Updated (IST)</th><th>Action</th></tr></thead><tbody>
@forelse($refunds as $r)<tr><td><a href="/transactions/{{ $r->payment_order_id }}">{{ $r->provider_ref }}</a></td><td>{{ $r->payer_name }}</td><td>INR {{ \HighEpsilon\Platform\Support\Money::format($r->amount_minor) }}</td><td>{{ $r->reason }}</td><td>{{ $r->status }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->updated_at, 'UTC')->timezone($tz)->format('d M Y H:i') }}</td>
<td>@if($r->status === 'requested')<form method="post" class="actions">@csrf<button formaction="/refunds/{{ $r->id }}/approve">Approve</button><button formaction="/refunds/{{ $r->id }}/reject" class="secondary">Reject</button></form>@elseif($r->status === 'approved')<form method="post" action="/refunds/{{ $r->id }}/process" class="actions">@csrf<button>Send to provider</button></form>@else — @endif</td></tr>@empty<tr><td colspan="7">No refunds match.</td></tr>@endforelse</tbody></table>@include('platform::partials.pager', ['pager' => $refunds])
@endsection
