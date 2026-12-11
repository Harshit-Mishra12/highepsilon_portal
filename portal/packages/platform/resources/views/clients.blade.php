@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')<h2>Practice clients</h2>
@if(\HighEpsilon\Platform\Support\PracticeAccess::allows($member,'manage_cases'))<div class="card"><h3>Add internal client</h3><form method="post">@csrf<label>Client name<input name="name" required maxlength="150"></label><label>Email<input name="email" type="email"></label><label>Mobile<input name="mobile" maxlength="30"></label><button>Add client record</button></form></div>@endif
@forelse($clients as $client)<article class="card"><h3>{{ $client->name }}</h3><p>{{ $client->email }} · {{ $client->mobile }}</p>
@if($client->portal_user_id)<span class="badge">Confirmed portal link</span>@elseif($client->pending_portal_user_id)<span class="badge">Waiting for Client confirmation</span>@else<span class="badge">Internal record only</span>@endif
@if(!$client->portal_user_id && \HighEpsilon\Platform\Support\PracticeAccess::allows($member,'share'))<form method="post" action="/practices/{{ $practice }}/clients/{{ $client->id }}/link">@csrf<label>Verified Client ID<input name="client_id" required placeholder="CLI-…"></label><label><span><input type="checkbox" name="confirm_recipient" value="1" required> I checked the intended recipient.</span></label><button>Request portal link</button></form>@endif</article>@empty<p>No permitted client records.</p>@endforelse
@include('platform::partials.pager', ['pager' => $clients])
@endsection
