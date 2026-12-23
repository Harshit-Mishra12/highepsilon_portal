@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<div class="dash-head">
  <div><h2>Practice clients</h2><p class="dash-sub">Internal client records and confirmed portal links</p></div>
  <span class="id-pill">{{ $clients->total() }} {{ $clients->total() === 1 ? 'client' : 'clients' }}</span>
</div>

@if(\HighEpsilon\Platform\Support\PracticeAccess::allows($member,'manage_cases'))
<section class="card compact-card">
  <h3>Add internal client</h3>
  <form method="post" class="compact-form">@csrf
    <div class="grid-2">
      <label>Client name<input name="name" required maxlength="150"></label>
      <label>Email<input name="email" type="email"></label>
      <label>Mobile<input name="mobile" maxlength="30"></label>
      <div class="filter-actions"><button class="small">Add client record</button></div>
    </div>
  </form>
</section>
@endif

@if($clients->isEmpty())
  <div class="card compact-card"><p class="muted" style="margin:0">No permitted client records.</p></div>
@else
  <div class="lawyer-grid">
    @foreach($clients as $client)
      <article class="card lawyer-card">
        <div class="lawyer-card-head">
          <span class="messenger-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}</span>
          <div class="lawyer-card-title">
            <h3>{{ $client->name }}</h3>
            <p>{{ $client->email ?: 'No email' }} · {{ $client->mobile ?: 'No mobile' }}</p>
          </div>
          @if($client->portal_user_id)<span class="badge">Confirmed portal link</span>@elseif($client->pending_portal_user_id)<span class="badge">Waiting confirmation</span>@else<span class="badge">Internal only</span>@endif
        </div>
        @if(!$client->portal_user_id && \HighEpsilon\Platform\Support\PracticeAccess::allows($member,'share'))
          <form method="post" action="/practices/{{ $practice }}/clients/{{ $client->id }}/link" class="compact-form" style="padding:10px 12px;background:var(--paper);border-radius:10px;border:1px solid var(--line)">@csrf
            <div class="grid-2">
              <label>Verified Client ID<input name="client_id" required placeholder="CLI-…"></label>
              <div class="filter-actions"><button class="small">Request portal link</button></div>
            </div>
            <label><span><input type="checkbox" name="confirm_recipient" value="1" required> I checked the intended recipient.</span></label>
          </form>
        @endif
      </article>
    @endforeach
  </div>
@endif
@include('platform::partials.pager', ['pager' => $clients])
@endsection
