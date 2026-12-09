@extends('platform::layout')
@section('content')
<h2>Account deletion requests</h2>
<p class="muted">Only verified requests can be processed. Completing closes the account, signs it out, revokes shares, hides its public profile and removes chat access. Records are retained until an owner-approved retention policy defines erasure.</p>
<div class="actions">@foreach(['verified'=>'Verified','requested'=>'Awaiting email confirmation','completed'=>'Completed','rejected'=>'Rejected / withdrawn'] as $key=>$label)<a href="/deletion-requests?status={{ $key }}" @if($status===$key) aria-current="page" @endif>{{ $label }}</a>@endforeach</div>
@forelse($requests as $item)<article class="card"><h3>{{ $item->name }} ({{ $item->account_type }})</h3><p>{{ $item->email }} · {{ $item->public_id }} · account {{ $item->account_status }} · via {{ str_replace('_',' ',$item->channel) }} · {{ $item->created_at }}</p>
@if($item->reason)<p class="prewrap">Reason: {{ $item->reason }}</p>@endif @if($item->resolution)<p class="prewrap">Resolution: {{ $item->resolution }}</p>@endif
@if($item->status==='verified')<form method="post" action="/deletion-requests/{{ $item->id }}">@csrf<label>Resolution (recorded and audited)<textarea name="resolution" required minlength="10" maxlength="2000"></textarea></label><div class="actions"><button name="decision" value="completed">Close account</button><button name="decision" value="rejected" class="secondary">Reject</button></div></form>@endif
</article>@empty<div class="card">No requests in this state.</div>@endforelse
@include('platform::partials.pager', ['pager' => $requests])
@endsection
