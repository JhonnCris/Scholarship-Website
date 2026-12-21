@props(['active'])
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $active }} · IskoLink</title><link rel="manifest" href="/manifest.webmanifest">
@vite(['resources/css/app.css','resources/js/app.js'])
</head><body class="public-site">
<header @class(['site-header'=>$active!=='Administration'])>
@if($active==='Notifications')<a class="inbox-back" href="/profile" aria-label="Back to profile"><x-icon name="arrow-left"/></a>@endif
<a class="wordmark" href="/">IskoLink.</a>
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
<div id="feedback" role="status" aria-live="polite" aria-atomic="true"></div>
</body></html>
