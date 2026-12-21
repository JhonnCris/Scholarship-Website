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
<x-navigation :active="$active" :items="['Home'=>['house','/'],'Explore'=>['compass','/search']]+(config('discovery.directory_only')?[]:['Open now'=>['calendar-check','/search?status[]=open&sort=deadline']])+($personal?['Saved'=>['bookmark-simple','/saved'],'Tracker'=>['clipboard-text','/tracker']]:[])"/>
<div class="row account">
@include('bell')
@auth
<a href="/profile" aria-label="Profile" @if(request()->routeIs('profile','study','privacy')) aria-current="page" @endif><x-icon name="user-circle"/></a>
@else
<a href="/login" class="signin-link">Sign in</a>
<a href="/register" class="btn join-link">Create account</a>
@endauth
</div>@endif</header>
{{ $slot }}
<div id="feedback" role="status" aria-live="polite" aria-atomic="true"></div>
</body></html>
