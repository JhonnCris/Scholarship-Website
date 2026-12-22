@props(['title','access'=>false])
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <link rel="icon" href="/iskolink.svg">
    <title>{{ $title }} · IskoLink Admin</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body @class(['admin-ui','admin-access'=>$access])>
<a class="admin-skip" href="#content">Skip to content</a>
@if($access)
    <div class="access-brand">
        <a href="/" class="admin-logo"><img src="/iskolink.svg" alt="" width="36" height="36">IskoLink.</a>
        <p>Scholarship administration</p>
    </div>
@else
    <button type="button" class="review-bell" data-dialog="review-alerts" data-alert-url="{{ route('staff.scholarship-notifications', [], false) }}" aria-haspopup="dialog" aria-label="Scholarship notifications">
        <x-icon name="bell-simple"/><span data-alert-total hidden aria-hidden="true"></span>
    </button>
    <aside class="admin-rail">
        <a href="/admin" class="admin-logo"><img src="/iskolink.svg" alt="" width="36" height="36">IskoLink.</a>
        <button class="admin-menu" type="button" hidden aria-controls="admin-nav admin-actions" aria-expanded="false">Menu <x-icon name="caret-down"/></button>
        <nav id="admin-nav" aria-label="Administration">
            @foreach([
                'admin'=>['house','Overview'],
                'admin/reviews'=>['clipboard-text','Scholarship verification'],
                'admin/sources'=>['seal-check','Trusted sources'],
                'admin/collection'=>['list-checks','Collection activity'],
                'admin/visitors'=>['user-circle','Visitors'],
                'admin/usage'=>['wallet','Free tier usage'],
                'admin/operations'=>['sliders-horizontal','Operations']
            ] as $path=>[$icon,$label])
                @continue(in_array($path,['admin/visitors','admin/usage']) && !auth()->user()->hasPermission('view-health'))
                @continue(in_array($path,['admin/sources','admin/collection']) && !auth()->user()->hasPermission('manage-sources'))
                <a href="/{{ $path }}" @if(request()->is($path) || ($path==='admin/reviews' && request()->is('admin/reviews/*'))) aria-current="page" @endif>
                    <x-icon :name="$icon"/>{{ $label }}
                </a>
            @endforeach
        </nav>
        <div id="admin-actions" class="rail-actions">
            <a href="/"><x-icon name="arrow-square-out"/>View site</a>
            <button type="button" data-dialog="logout"><x-icon name="sign-out"/>Sign out</button>
        </div>
    </aside>
    <x-dialog id="review-alerts" title="Scholarship notifications">
        <p data-alert-status>Checking review queues…</p>
        @if(auth()->user()->hasPermission('manage-sources'))
            <a class="review-alert" href="/admin/sources"><x-icon name="compass"/><span>New discoveries<small>Check announcements from official sources</small></span><strong data-discoveries>—</strong></a>
        @endif
        <a class="review-alert" href="{{ route('reviews', ['state'=>'pending']) }}"><x-icon name="clipboard-text"/><span>Pending approval<small>Review listings before publication</small></span><strong data-pending>—</strong></a>
    </x-dialog>
    <x-dialog id="logout" title="Sign out of administration?">
        <p>You’ll need your password and a new authenticator code to return.</p>
        <form action="{{ route('logout') }}" method="post">@csrf<x-dialog-actions><x-button type="submit">Sign out</x-button></x-dialog-actions></form>
    </x-dialog>
@endif
{{ $slot }}
<div id="feedback" role="status" aria-live="polite" aria-atomic="true"></div>
</body>
</html>
