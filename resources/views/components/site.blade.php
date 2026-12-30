@props(['active', 'pageTitle' => null, 'description' => null])
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#142B4A">
<meta name="description" content="{{ $description ?: 'Find scholarships in the Philippines. Compare eligibility, benefits and deadlines, then apply through official provider websites. IskoLink is free and independent.' }}">
@if(request()->routeIs('home','search','details'))
<link rel="canonical" href="{{ url()->current() }}">
@endif
<meta name="referrer" content="no-referrer">
@unless(\App\VisitorPresence::excluded(request()) || request()->attributes->has('betaGuest') || $active==='Administration')
<meta name="visitor-presence" content="{{ csrf_token() }}" data-url="{{ route('presence', [], false) }}" @if(\App\Http\Middleware\CountVisits::countsPage(request())) data-recorded @endif>
@endunless
<link rel="icon" href="/iskolink.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/iskolink-192.png">
<title>{{ $pageTitle ?? match(request()->route()?->getName()) {'home'=>'Scholarships in the Philippines for Filipino Students', 'search'=>'Search Philippine Scholarships by Eligibility and Deadline', default=>$active} }} · IskoLink</title><link rel="manifest" href="/manifest.webmanifest">
@if(app()->environment('production') && !config('discovery.directory_only'))
<meta name="public-offline" content="/catalog-worker.js">
@endif
@vite(['resources/css/app.css','resources/js/app.js'])
</head><body class="public-site">
<header @class(['site-header'=>$active!=='Administration'])>
@if($active==='Notifications')<a class="inbox-back" href="/profile" aria-label="Back to profile"><x-icon name="arrow-left"/></a>@endif
<a class="wordmark" href="/"><img src="/iskolink.svg" alt="" width="36" height="36">IskoLink.</a>
@if($active==='Administration')
<a href="/admin">Administration</a>
@else
@php($personal=auth()->user()?->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
<x-navigation :active="$active" :items="['Home'=>['house','/'],'Explore'=>['compass','/search']]+(config('discovery.directory_only')?[]:['Open now'=>['calendar-check','/search?status[]=open&sort=deadline']])+($personal?['Saved'=>['bookmark-simple','/saved']]+(request()->attributes->has('betaGuest')?[]:['Tracker'=>['clipboard-text','/tracker']]):[])"/>
<div class="row account">
@unless(request()->attributes->has('betaGuest')) @include('bell') @endunless
@auth
@if(request()->attributes->has('betaGuest'))
<form method="post" action="/logout">@csrf<button type="submit" class="btn secondary">Sign out</button></form>
@elseif(session('staff_id') === auth()->id() && auth()->user()->hasVerifiedEmail() && auth()->user()->hasRole(...\App\Identity\StaffSecurity::ROLES) && auth()->user()->hasPermission('review'))
<a href="{{ route('staff') }}" class="admin-return"><x-icon name="arrow-left"/>Back to admin</a>
@else
<a href="/profile" aria-label="Profile" @if(request()->routeIs('profile','study','privacy')) aria-current="page" @endif><x-icon name="user-circle"/></a>
@endif
@else
<a href="/login" class="signin-link">Sign in</a>
<a href="/register" class="btn join-link">Create account</a>
@endauth
</div>@endif</header>
@if(session('beta_number'))
    <p class="wrap" role="status"><strong>Account ready. Your tester number is {{ session('beta_number') }}.</strong> Use it with your password to sign in next time.</p>
@endif
@include('beta-notice')
{{ $slot }}
@if(app()->environment('production'))
<footer class="wrap" aria-label="Help and policies">
<p class="muted site-disclaimer"><strong>IskoLink is a free, independent scholarship directory.</strong>
We are not affiliated with or endorsed by any government agency, university, foundation or scholarship provider.
Before applying, confirm deadlines, eligibility and requirements on the provider’s official website.</p>
<div class="row"><a href="/help">Help and support</a><a href="/privacy-notice">Privacy Notice</a><a href="/terms">Terms and Conditions</a></div>
</footer>
@endif
<div id="feedback" role="status" aria-live="polite" aria-atomic="true"></div>
</body></html>
