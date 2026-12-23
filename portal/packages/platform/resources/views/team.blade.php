@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
<div class="dash-head"><div><h2>Team and lawyer seats</h2><p class="dash-sub">Manage practice members, roles, and seat invitations</p></div></div>
<div class="status-grid compact-tiles"><article><span>USED</span><strong>{{ $seats['used'] }}</strong></article><article><span>RESERVED</span><strong>{{ $seats['reserved'] }}</strong></article><article><span>PLAN CAPACITY</span><strong>{{ $seats['capacity'] ?? 'Not configured' }}</strong></article></div>

<div class="dash-grid">
  <section class="card compact-card">
    <h3>Team members</h3>
    @foreach($members as $person)
      <div class="file-item">
        <div class="file-item-head">
          <div class="file-item-info">
            <div class="file-item-title"><strong>{{ $person->name }}</strong> <span class="badge">{{ $person->status }}</span></div>
            <p class="file-item-meta">{{ $person->email }} · {{ str_replace('_',' ',$person->role) }}</p>
          </div>
          @if($person->user_id !== auth()->id())
            <form method="post" action="/practices/{{ $practice }}/team/members/{{ $person->user_id }}" style="margin:0">@csrf<input type="hidden" name="status" value="{{ $person->status === 'active' ? 'inactive' : 'active' }}"><button class="secondary small">{{ $person->status === 'active' ? 'Deactivate member' : 'Reactivate member' }}</button></form>
          @endif
        </div>
      </div>
    @endforeach
  </section>

  <section class="card compact-card">
    <h3>Invite an individual</h3>
    <form method="post" action="/practices/{{ $practice }}/team/invitations" class="compact-form">@csrf
      <div class="grid-2"><label>Email<input type="email" name="email" required></label><label>Assigned role<select name="role">@foreach(['junior_lawyer','senior_lawyer','clerk','accountant'] as $role)<option value="{{ $role }}">{{ str_replace('_',' ',$role) }}</option>@endforeach</select></label></div>
      <label><span><input type="checkbox" name="fees" value="1"> Explicitly grant fee-record access to an accountant (no payout/refund authority).</span></label>
      <div class="actions"><button class="small">Reserve eligible invitation</button></div>
    </form>
  </section>
</div>

<section class="card compact-card">
  <h3>Invitation history</h3>
  @forelse($invitations as $invitation)
    <div class="file-item">
      <div class="file-item-head">
        <div class="file-item-info">
          <div class="file-item-title"><strong>{{ $invitation->email }}</strong> <span class="badge">{{ $invitation->status }}</span></div>
          <p class="file-item-meta">{{ str_replace('_',' ',$invitation->role) }} · expires {{ \Illuminate\Support\Carbon::parse($invitation->expires_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST</p>
        </div>
        @if(in_array($invitation->status,['pending','awaiting_approval']))
          <form method="post" action="/practices/{{ $practice }}/team/invitations/{{ $invitation->id }}/cancel" style="margin:0">@csrf<button class="secondary small">Cancel invitation</button></form>
        @endif
      </div>
    </div>
  @empty
    <p class="muted" style="margin:0">No invitations yet.</p>
  @endforelse
</section>
@endsection
