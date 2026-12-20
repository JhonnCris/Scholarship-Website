<x-site :active="$home?'Home':'Explore'">
<div role="main">
<form action="/search" method="get" id="catalog">
<section class="hero">
<div class="wrap intro">
<div class="stack">
<h1>{{ $home?'Find your next opportunity.':'Explore scholarships' }}</h1>
<p class="muted">{{ $home?'Discover scholarships from trusted sources across the Philippines.':'Find opportunities by keyword, education level, location or provider.' }}</p>
<div class="row searchbox"><x-search :value="$filters['q']??''" maxlength="150"/><x-button type="submit">Search</x-button></div>
@if($home)
<div class="row chips"><a class="chip current" href="/search">All opportunities</a>
@foreach($options['categories'] as $id=>$name)<a class="chip" href="{{ route('search',['categories'=>[$id]]) }}">{{ $name }}</a>@endforeach</div>
@endif
</div>
@if($home)<aside class="notice"><h3 class="row"><x-icon name="seal-check"/>Source-first discovery</h3>
<p>Every published listing links back to its original source. Always confirm the latest requirements before applying.</p></aside>@endif
</div></section>
@if($matches??false)
@include('recommendations')
@else
<div class="wrap catalog-grid {{ $home?'home-grid':'' }}">
@unless($home)
<div class="filter-panel" id="filter-panel">
<aside class="panel stack" id="filter-body">
<div class="row spread"><h2>Filters</h2><a href="/search">Clear all</a></div>
@foreach(['type'=>'Provider type','levels'=>'Education level','regions'=>'Location','status'=>'Application status','categories'=>'Category'] as $key=>$label)
<details @if($loop->index<4) open @endif><summary>{{ $label }}</summary>
@foreach(($key==='status'?['open'=>'Open','upcoming'=>'Upcoming','closed'=>'Closed','unknown'=>'Unknown']:$options[$key]) as $id=>$name)
<label class="row"><input type="checkbox" name="{{ $key }}[]" value="{{ $id }}" @checked(in_array($id,$filters[$key]??[]))>{{ $key==='regions' && $name==='XI'?'Davao Region':$name }}</label>
@endforeach</details>
@endforeach
@foreach(['provider'=>'Provider','cycle'=>'Academic year','by'=>'Deadline by'] as $key=>$label)
<x-field :name="$key" :label="$label" :value="$filters[$key]??''" :type="$key==='by'?'date':'text'"/>
@endforeach
<div class="row"><x-button type="submit">Apply filters</x-button><a class="btn secondary" href="/search">Reset</a></div>
</aside></div>
<dialog id="filters" aria-label="Filter scholarships"><button type="button" class="close" aria-label="Close filters"><x-icon name="x"/></button></dialog>
@endunless
<section class="stack results">
@if(auth()->user()?->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
<p class="muted">Compare your study profile with published criteria. Only the provider can confirm eligibility.</p>
<a class="row" href="/search?matches=1"><x-icon name="user-circle"/>Potential matches for my study profile</a>
@endif
<div class="row spread">
<h2>{{ $home?'Latest opportunities':'Search results' }}</h2>
@if(!$home)
<x-button secondary class="filter-toggle" data-dialog="filters"><x-icon name="sliders-horizontal" size="16"/>Filters</x-button>
<select name="sort" aria-label="Sort results">@foreach(['newest'=>'Newest','deadline'=>'Nearest deadline','relevance'=>'Relevance','updated'=>'Recently updated'] as $key=>$label)
<option value="{{ $key }}" @selected(($filters['sort']??'')===$key)>{{ $label }}</option>@endforeach</select>
@else<a href="/search" aria-label="Filter scholarships"><x-icon name="sliders-horizontal"/></a>@endif
</div>
@forelse($items as $item)
<x-listing :title="$item->title" :provider="$item->provider" :category="strtoupper($item->provider_type).' · '.ucfirst($item->availability)" :summary="$item->summary" :deadline="$item->deadline??'Not confirmed'" :details="route('details',['slug'=>$item->slug]+$filters)"/>
@empty
<article><h3>No matching scholarships</h3><p>{{ $home?'No verified announcements are currently available.':'Try another keyword or clear your filters.' }}</p>
@unless($home)<a href="/search">Clear filters</a>@endunless</article>
@endforelse
@if($home)<a class="btn secondary" href="/search">Browse all opportunities</a>
@else<div class="row">@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</div>@endif
</section>
@if($home)
<aside class="panel stack"><h2>Browse by category</h2>
@foreach($options['categories'] as $id=>$name)
<a class="row category" href="{{ route('search',['categories'=>[$id]]) }}"><x-icon :name="['graduation-cap','wallet','list-checks','map-pin'][$loop->index]??'graduation-cap'"/>{{ $name }}<x-icon name="arrow-right"/></a>
@endforeach
<h3>Stay informed</h3><p class="muted">Check opening dates and upcoming deadlines.</p>
<a href="/search?status[]=open">Open applications</a><a href="/search?status[]=open&sort=deadline">Nearest deadlines</a>
@guest<a class="btn" href="/register">Create a free account</a>@endguest
</aside>
@endif
</div>
@endif
</form>
</div>
</x-site>
