<x-site active="Saved">
<main class="wrap stack recommendations">
<div class="row spread"><h1>Saved scholarships</h1>@unless(request()->attributes->has('betaGuest'))<a href="/tracker">Personal tracker</a>@endunless</div>
@if(config('discovery.official') && !request()->attributes->has('betaGuest'))<a href="/saved/providers">Saved provider pages</a>@endif
<p>Compare deadlines and open a scholarship to review its eligibility and application instructions.</p>
@forelse($items as $item)
<article class="panel stack">
<h2><a href="{{ route('details',$item->slug) }}">{{ $item->title }}</a></h2>
<p>{{ $item->provider }} · {{ ucfirst($item->availability) }} @if($item->deadline) · Deadline {{ Illuminate\Support\Carbon::parse($item->deadline)->format('M j, Y') }} @endif</p>
@include('library-actions',['saved'=>true,'tracked'=>$tracking->contains($item->id)])
</article>
@empty<p>No saved scholarships yet. <a href="/search">Explore scholarships</a></p>
@endforelse
<div class="row">
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
</div>
</main></x-site>
