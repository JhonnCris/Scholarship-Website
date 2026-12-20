<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>IskoLink · Component states</title>
<link rel="manifest" href="/manifest.webmanifest">
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
<main>
<h1>Component states</h1>
<p class="muted">Reusable instances · editable text · token-bound colors</p>
<hr>
<h2>Buttons and search</h2>
<div class="row"><x-button data-dialog="sample">View official source</x-button><x-button secondary data-dialog="sample">Save scholarship</x-button></div>
<x-search/>
<h2>Filter states</h2>
<div class="row"><x-chip selected>All opportunities</x-chip><x-chip>Government</x-chip><x-chip class="soft">Undergraduate</x-chip></div>
<h2>Navigation states</h2>
@php($icons=['Home'=>'house','Explore'=>'compass','Saved'=>'bookmark-simple','Tracker'=>'clipboard-text','Profile'=>'user-circle'])
@foreach(['Default','Selected'] as $state)
<div class="row states"><span>{{ $state }}</span>@foreach($icons as $label=>$icon)<small><x-icon :name="$icon" :fill="$state==='Selected'"/>{{ $label }}</small>@endforeach</div>
@endforeach
<h2>Source status</h2>
<div class="row">@foreach(['verified','pending','recheck','reported'] as $status)<x-badge :status="$status"/>@endforeach</div>
<p class="muted">Show the original source and last verification date wherever the published status is shown.</p>
<hr>
<h2>Scholarship list item</h2>
<x-listing category="PRIVATE FOUNDATION · SAMPLE" title="College access scholarship" provider="Sample Education Foundation" summary="Tuition and school allowance support for qualified undergraduate students." deadline="check source" details="#sample-note">
<x-slot:bookmark><x-icon name="bookmark-simple"/></x-slot:bookmark>
</x-listing>
<p id="sample-note">Local design preview only. This sample is not a scholarship announcement.</p>
<x-dialog id="sample" title="Design preview"><p>This sample has no live destination or account.</p></x-dialog>
</main>
</body></html>
