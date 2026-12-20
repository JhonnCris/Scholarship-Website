@props(['active','items','admin'=>false])
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $active }} · IskoLink</title>
<link rel="manifest" href="/manifest.webmanifest">
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body @class(['administration'=>$admin])>
<header>
    <span class="wordmark">IskoLink.</span>
    @if($admin)
        <span class="muted">Administration</span>
    @else
        <x-navigation :items="$items" :active="$active"/>
    @endif
    <div class="row account">{{ $account ?? '' }}</div>
</header>
<div class="workspace">
    @if($admin)<x-navigation :items="$items" :active="$active" admin/>@endif
    <main>{{ $slot }}</main>
</div>
</body>
</html>
