@props(['active'])
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $active }} · IskoLink</title><link rel="manifest" href="/manifest.webmanifest">
@vite(['resources/css/app.css','resources/js/app.js'])
</head><body class="public-site">
<header>
@if($active==='Notifications')<a class="inbox-back" href="/profile" aria-label="Back to profile"><x-icon name="arrow-left"/></a>@endif
<a class="wordmark" href="/">IskoLink.</a>
@if($active==='Administration')
<a href="/admin">Administration</a>
@else
@php($personal=auth()->user()?->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
<x-navigation :active="$active" :items="['Home'=>['house','/'],'Explore'=>['compass','/search']]+($personal?['Saved'=>['bookmark-simple','/saved'],'Tracker'=>['clipboard-text','/tracker']]:[])+['Profile'=>['user-circle','/profile']]"/>
<div class="row account">
@include('bell')
<a href="/profile" aria-label="Profile"><x-icon name="user-circle"/></a>
@guest<a href="/login" class="btn secondary">Sign in</a>@endguest
</div>@endif</header>
{{ $slot }}
</body></html>
