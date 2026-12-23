@extends('platform::layout')
@section('content')
@php($base = "/practices/$practice")
@include('platform::workspace-nav')<h2>Team chat groups</h2>
<p class="muted">Firm groups are internal to the practice. Firm Administrators manage membership and always have access.</p>
@forelse($groups as $group)<article class="card"><h3><a href="/messages/{{ $group->id }}">{{ $group->title }}</a></h3>
@if(\HighEpsilon\Platform\Support\PracticeAccess::allows($member,'manage_team'))<form method="post" action="{{ $base }}/groups/{{ $group->id }}/members">@csrf<fieldset><legend>Members</legend>@foreach($team as $person)<label><span><input type="checkbox" name="members[]" value="{{ $person->id }}" @checked(($current[$group->id] ?? collect())->contains('user_id', $person->id))> {{ $person->name }} ({{ str_replace('_',' ',$person->role) }})</span></label>@endforeach</fieldset><button class="secondary">Save members</button></form>@endif
</article>@empty<div class="card">No groups yet.</div>@endforelse
@if(\HighEpsilon\Platform\Support\PracticeAccess::allows($member,'manage_team'))<section class="card"><h3>New group</h3><form method="post" action="{{ $base }}/groups" class="compact-form">@csrf<label>Name<input name="title" required maxlength="120"></label><fieldset><legend>Members</legend><div class="compact-checks">@foreach($team as $person)<label><span><input type="checkbox" name="members[]" value="{{ $person->id }}"> {{ $person->name }} ({{ str_replace('_',' ',$person->role) }})</span></label>@endforeach</div></fieldset><div class="actions"><button>Create group</button></div></form></section>@endif
@endsection
