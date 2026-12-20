@php($openOnly=($filters['status']??[])===['open'])
<x-site :active="$openOnly?'Open now':'Explore'">
<div role="main">
<form action="/search" method="get" id="catalog">
<section class="hero">
    <div class="wrap explore-intro">
        <h1>{{ $openOnly?'Open scholarships':'Explore scholarships' }}</h1>
        <p>{{ $openOnly?'These scholarships are accepting applications now. Check the deadline before applying.':'Find opportunities by keyword, education level, location or provider.' }}</p>
        <div class="searchbox" role="search"><x-search :value="$filters['q']??''" maxlength="150"/><x-button type="submit">Search</x-button></div>
    </div>
</section>
@if($matches??false)
@include('recommendations')
@else
<div class="wrap catalog-grid">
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
<section class="stack results">
@if(auth()->user()?->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
<p class="muted">Compare your study profile with published criteria. Only the provider can confirm eligibility.</p>
<a class="row" href="/search?matches=1"><x-icon name="user-circle"/>Potential matches for my study profile</a>
@endif
<div class="row spread">
<h2>Search results</h2>
<x-button secondary class="filter-toggle" data-dialog="filters"><x-icon name="sliders-horizontal" size="16"/>Filters</x-button>
<select name="sort" aria-label="Sort results">@foreach(['newest'=>'Newest','deadline'=>'Nearest deadline','relevance'=>'Relevance','updated'=>'Recently updated'] as $key=>$label)
<option value="{{ $key }}" @selected(($filters['sort']??'')===$key)>{{ $label }}</option>@endforeach</select>
</div>
@forelse($items as $item)
<x-listing :type="$item->provider_type" :title="$item->title" :provider="$item->provider" :category="strtoupper($item->provider_type).' · '.ucfirst($item->availability)" :summary="$item->summary" :deadline="$item->deadline??'Not confirmed'" :details="route('details',['slug'=>$item->slug]+$filters)"/>
@empty
<article><h3>No matching scholarships</h3><p>Try another keyword or clear your filters.</p>
<a href="/search">Clear filters</a></article>
@endforelse
<div class="row">@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</div>
</section>
</div>
@endif
</form>
</div>
</x-site>
