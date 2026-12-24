<!doctype html>
@php
    // The Website names the portal after whoever is signed in; visitors and practice staff see the combined name.
    $portalLabel = config('platform.surface') !== 'website' ? 'Platform Administration'
        : (['lawyer' => 'Lawyer Portal', 'client' => 'Client Portal'][auth()->user()?->account_type] ?? 'Lawyer & Client Portal');
@endphp
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="same-origin"><title>HighEpsilon — {{ config('platform.surface') === 'website' ? $portalLabel : config('platform.title') }}</title><link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}"></head>
@php
    $website = config('platform.surface') === 'website';
    $shell = trim($__env->yieldContent('shell')) ?: (auth()->check() ? 'app' : 'public');
    $icons = [
        'home' => 'M3 11l9-8 9 8M5 10v10h14V10',
        'search' => 'M11 4a7 7 0 1 0 0 14a7 7 0 0 0 0-14zM20 20l-4.2-4.2',
        'grid' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
        'briefcase' => 'M3 8h18v12H3zM8 8V5h8v3M3 13h18',
        'user' => 'M12 12a4 4 0 1 0 0-8a4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
        'inbox' => 'M4 13l2-8h12l2 8v7H4zM4 13h5l1 2h4l1-2h5',
        'file' => 'M6 3h8l4 4v14H6zM14 3v4h4M9 13h6M9 17h6',
        'chat' => 'M4 5h16v11H9l-5 4z',
        'bell' => 'M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4',
        'help' => 'M12 21a9 9 0 1 0 0-18a9 9 0 0 0 0 18zM9.6 9.2a2.5 2.5 0 1 1 3.4 2.3c-.6.3-1 .8-1 1.5M12 17h.01',
        'settings' => 'M4 7h10M18 7h2M4 17h4M12 17h8M16 5v4M10 15v4',
        'shield' => 'M12 3l8 3v6c0 5-3.5 8-8 9c-4.5-1-8-4-8-9V6z',
        'users' => 'M9 11a4 4 0 1 0 0-8a4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M16 3.6a4 4 0 0 1 0 7.3M22 21a7 7 0 0 0-4-6.3',
        'check' => 'M5 3h14v18H5zM9 12l2 2 4-4',
        'card' => 'M3 6h18v12H3zM3 10h18M7 15h4',
        'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14',
        'logout' => 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h11',
        'id' => 'M3 5h18v14H3zM8 11a2 2 0 1 0 0-4a2 2 0 0 0 0 4zM5 16a3 3 0 0 1 6 0M14 9h4M14 13h4',
    ];
    $icon = fn ($name) => '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="'.$icons[$name].'"/></svg>';
    $active = function ($href) { $path = ltrim($href, '/'); return $path === '' ? request()->is('/') : request()->is($path, $path.'/*'); };
    $items = [];
    if (auth()->check()) {
        $user = auth()->user();
        if ($website) {
            $items[] = ['/dashboard', 'Dashboard', 'grid', null];
            if ($user->account_type !== 'lawyer') $items[] = ['/lawyers', 'Book a lawyer', 'search', null];
            if (in_array($user->account_type, ['lawyer', 'staff'])) $items[] = ['/practices', 'Practices', 'briefcase', null];
            if ($user->account_type === 'lawyer') array_push($items, ['/profile', 'Profile', 'id', null], ['/availability', 'Availability', 'check', null]);
            if ($user->account_type === 'client') array_push($items, ['/my-documents', 'My documents', 'file', null], ['/shared-with-me', 'Shared with me', 'inbox', null]);
            if (\HighEpsilon\Platform\Api\Chrome::payments() !== 'none' && in_array($user->account_type, ['lawyer', 'client'])) $items[] = ['/bookings', $user->account_type === 'lawyer' ? 'Consultations' : 'My bookings', 'briefcase', null];
            if (\HighEpsilon\Platform\Api\Chrome::payments() !== 'none' && $user->account_type === 'lawyer') $items[] = ['/earnings', 'Earnings', 'card', null];
            $items[] = ['/files', 'Files', 'file', null];
            $items[] = ['/messages', 'Messages', 'chat', \HighEpsilon\Platform\Api\Chrome::messages()];
            $items[] = ['/notifications', 'Notifications', 'bell', \HighEpsilon\Platform\Api\Chrome::notices()];
            if ($user->account_type !== 'client') $items[] = ['/plans', 'Plans & pricing', 'card', null];
        } else {
            $can = fn ($capability) => \HighEpsilon\Platform\Support\AdminAccess::can($user, $capability);
            $items[] = ['/dashboard', 'Overview', 'grid', null];
            if ($can('review_lawyers')) { $items[] = ['/applications', 'Lawyer queue', 'check', null]; $items[] = ['/profiles', 'Profiles', 'id', null]; }
            if ($can('manage_accounts')) { $items[] = ['/accounts', 'Accounts', 'users', null]; $items[] = ['/practices', 'Practices', 'briefcase', null]; $items[] = ['/deletion-requests', 'Deletion requests', 'trash', null]; }
            if ($can('manage_plans')) { $items[] = ['/plans', 'Plans', 'card', null]; $items[] = ['/rates', 'Page rates', 'card', null]; }
            if ($can('manage_refunds')) { $items[] = ['/transactions', 'Transactions', 'card', null]; $items[] = ['/refunds', 'Refunds', 'card', null]; $items[] = ['/payouts', 'Payouts', 'card', null]; $items[] = ['/reconciliation', 'Reconciliation', 'check', null]; }
            if ($can('manage_refunds') || $can('manage_accounts')) $items[] = ['/reports', 'Reports', 'file', null];
            if ($can('manage_templates')) $items[] = ['/templates', 'Templates', 'file', null];
            if ($can('support')) $items[] = ['/support', 'Support', 'help', null];
            if ($can('view_audit')) $items[] = ['/audit', 'Audit', 'shield', null];
            if ($can('manage_settings')) { $items[] = ['/health', 'System health', 'check', null]; $items[] = ['/settings', 'Settings', 'settings', null]; }
            if (\HighEpsilon\Platform\Support\AdminAccess::isSuper($user)) $items[] = ['/staff', 'Staff', 'users', null];
        }
    }
    $roles = ['lawyer' => 'Lawyer', 'client' => 'Client', 'staff' => 'Practice staff'];
@endphp
<body class="shell-{{ $shell }}">
<a class="skip" href="#main">Skip to content</a>
@if($shell === 'app')
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-hidden="true">
<div class="app">
  <aside class="sidebar">
    <a class="brand" href="{{ $website ? '/dashboard' : '/dashboard' }}"><span class="mark">Ω</span><span>HighEpsilon<small>{{ $portalLabel }}</small></span></a>
    <nav class="side-nav" aria-label="Main">
      @foreach($items as [$href, $label, $glyph, $count])
        <a href="{{ $href }}" @if($active($href)) aria-current="page" @endif>{!! $icon($glyph) !!}<span>{{ $label }}</span>@if($count)<span class="badge">{{ $count }}</span>@endif</a>
      @endforeach
    </nav>
    <div class="side-user">
      <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
      <span class="who"><strong>{{ auth()->user()->name }}</strong><small>{{ $website ? ($roles[auth()->user()->account_type] ?? ucfirst((string) auth()->user()->account_type)) : 'Administrator' }}</small></span>
      <form action="/logout" method="post">@csrf<button class="icon-button" title="Sign out" aria-label="Sign out">{!! $icon('logout') !!}<span class="sr">Sign out</span></button></form>
    </div>
  </aside>
  <label for="nav-toggle" class="scrim" aria-hidden="true"></label>
  <div class="main">
    <header class="topbar">
      <label for="nav-toggle" class="menu-button" title="Menu"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span class="sr">Menu</span></label>
      <span class="topbar-title">{{ $portalLabel }}</span>
      @php($unreadNotices = $website ? \HighEpsilon\Platform\Api\Chrome::notices() : 0)
      <span class="topbar-actions">
        @if($website)
          @if(auth()->user()->account_type === 'client')<a href="/lawyers" class="topbar-plan" title="Find a lawyer">{!! $icon('search') !!}<span>Find a lawyer</span></a>@else<a href="/plans" class="topbar-plan" title="Plans &amp; pricing">{!! $icon('card') !!}<span>Plans</span></a>@endif
          <a href="/notifications" class="icon-button topbar-bell" title="Notifications">{!! $icon('bell') !!}@if($unreadNotices)<span class="bell-badge">{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>@endif<span class="sr">Notifications</span></a>
        @endif
        <div class="user-menu" data-user-menu>
          <button type="button" class="user-trigger" aria-haspopup="menu" aria-expanded="false">
            <span class="avatar small" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <span class="user-trigger-name">{{ auth()->user()->name }}</span>
            <svg class="user-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
          </button>
          <div class="user-dropdown" role="menu">
            <div class="user-dropdown-head">
              <strong>{{ auth()->user()->name }}</strong>
              <small>{{ $website ? ($roles[auth()->user()->account_type] ?? ucfirst((string) auth()->user()->account_type)) : 'Administrator' }}</small>
            </div>
            @if($website)
              <a href="/account" role="menuitem" @if($active('/account')) aria-current="page" @endif>{!! $icon('user') !!}<span>Account</span></a>
              <a href="/security" role="menuitem" @if($active('/security')) aria-current="page" @endif>{!! $icon('shield') !!}<span>Sign-in security</span></a>
              <a href="/support" role="menuitem" @if($active('/support')) aria-current="page" @endif>{!! $icon('help') !!}<span>Support</span></a>
            @else
              <a href="/security" role="menuitem" @if($active('/security')) aria-current="page" @endif>{!! $icon('shield') !!}<span>Sign-in security</span></a>
            @endif
            <hr class="user-dropdown-sep">
            <form action="/logout" method="post" class="user-dropdown-logout">
              @csrf
              <button type="submit" role="menuitem">{!! $icon('logout') !!}<span>Log out</span></button>
            </form>
          </div>
        </div>
      </span>
    </header>
    <main id="main" class="content">
      @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
      @include('platform::partials.verify-test-link')
      @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
      @yield('content')
    </main>
    @include('platform::partials.footer')
  </div>
</div>
@if($website && ! request()->is('notifications'))@include('platform::partials.web-push')@endif
@elseif($shell === 'auth')
<div class="auth">
  <aside class="auth-panel">
    <a class="brand" href="/"><span class="mark">Ω</span><span>HighEpsilon<small>{{ $portalLabel }}</small></span></a>
    <div class="auth-copy">
      <h1>More clarity.<br>Better legal work.</h1>
      <p>A private workspace for professional practice and client relationships.</p>
      <ul class="points"><li>Your records stay private until you share them</li><li>Account activation and professional review are separate steps</li><li>Key actions are kept in an audit trail</li></ul>
    </div>
    <p class="auth-foot">Private by design. Permission by purpose.</p>
  </aside>
  <div class="auth-main">
    <main id="main" class="auth-card">
      @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
      @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
      @yield('content')
    </main>
    @include('platform::partials.footer')
  </div>
</div>
@else
<header class="site-header">
  <div class="wrap">
    <a class="brand" href="/"><span class="mark">Ω</span><span>HighEpsilon<small>{{ $portalLabel }}</small></span></a>
    <nav class="site-nav" aria-label="Main">
      @if($website)<a href="/" @if($active('/')) aria-current="page" @endif>Home</a><a href="/lawyers" @if($active('/lawyers')) aria-current="page" @endif>Find a lawyer</a><a href="/plans" @if($active('/plans')) aria-current="page" @endif>Plans</a>@else<span>Platform Administration</span>@endif
      @auth<a class="button" href="/dashboard">Open dashboard</a>@else<a class="text-link" href="/login">Sign in</a>@if($website)<a class="button" href="/register/lawyer">Get started</a>@endif @endauth
    </nav>
  </div>
</header>
<main id="main" class="content {{ $shell }}">
  @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
  @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  @yield('content')
</main>
@include('platform::partials.footer')
@endif
<script>
(function(){
  var eye='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var eyeOff='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.5 6.6C3.7 8.4 2 12 2 12s3.6 7 10 7c1.7 0 3.2-.4 4.5-1M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  document.querySelectorAll('input[type=password]').forEach(function(input){
    if(input.closest('.pw')) return;
    var wrap=document.createElement('span'); wrap.className='pw';
    input.parentNode.insertBefore(wrap,input); wrap.appendChild(input);
    var b=document.createElement('button'); b.type='button'; b.className='pw-toggle'; b.setAttribute('data-password-toggle','');
    b.setAttribute('aria-label','Show password'); b.setAttribute('aria-pressed','false'); b.title='Show password'; b.innerHTML=eye;
    b.addEventListener('click',function(){
      var show=input.type==='password'; input.type=show?'text':'password';
      b.innerHTML=show?eyeOff:eye; b.setAttribute('aria-pressed',show?'true':'false');
      var l=show?'Hide password':'Show password'; b.setAttribute('aria-label',l); b.title=l; input.focus();
    });
    wrap.appendChild(b);
  });
  document.querySelectorAll('[data-user-menu]').forEach(function(menu){
    var trigger=menu.querySelector('.user-trigger');
    if(!trigger) return;
    function setOpen(open){
      menu.classList.toggle('open',open);
      trigger.setAttribute('aria-expanded',open?'true':'false');
    }
    trigger.addEventListener('click',function(e){
      e.stopPropagation();
      setOpen(!menu.classList.contains('open'));
    });
    document.addEventListener('click',function(e){
      if(!menu.contains(e.target)) setOpen(false);
    });
    document.addEventListener('keydown',function(e){
      if(e.key==='Escape') setOpen(false);
    });
  });
})();
</script>
</body></html>
