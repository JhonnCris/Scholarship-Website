@php($openOnly=($filters['status']??[])===['open'])
<x-site :active="$openOnly?'Open now':'Explore'">
<div role="main">
<form action="/search" method="get" id="catalog">
<section class="hero">
    <div class="wrap explore-intro">
        <h1>{{ $openOnly?'Open scholarships':'Explore scholarships' }}</h1>
        <p>{{ $openOnly?'These scholarships are accepting applications now. Check the deadline before applying.':'Find opportunities by keyword, education level, location or provider.' }}</p>
        @if(config('discovery.official'))<p>@unless(request()->attributes->has('betaGuest'))<a href="/providers">Browse official provider pages</a> · @endunless<a href="/search?status[]=closed">Closed scholarships</a></p>@endif
        <div class="searchbox" role="search"><x-search :value="$filters['q']??''" maxlength="150"/><x-button type="submit">Search</x-button></div>
    </div>
</section>
@if($matches??false)
@include('recommendations')
@else
<div class="wrap catalog-grid">
<div class="filter-panel" id="filter-panel">
<aside class="panel" id="filter-body" aria-label="Scholarship filters">
    <div class="row spread filter-head">
        <h2><x-icon name="sliders-horizontal" size="20"/>Filters</h2>
        <a href="{{ route('search',array_intersect_key($filters,array_flip(['q','sort']))) }}">Clear all</a>
        <button class="dialog-close" type="button" data-dismiss aria-label="Close filters" tabindex="0"><x-icon name="x" size="20"/></button>
    </div>
    <div class="filter-groups">
        @foreach(['status'=>'Application status','levels'=>'Education level','regions'=>'Location','type'=>'Provider type','categories'=>'Category'] as $key=>$label)
            <details name="filter-group" @if($loop->first && !empty($filters['status'])) open @endif>
                <summary>{{ $label }}<span class="selection-count">{{ count($filters[$key]??[])?:'' }}</span><x-icon name="caret-down" size="16"/></summary>
                @if($key==='regions')
                    <input id="region-query" type="search" aria-label="Find a region" placeholder="Find a region">
                    <p role="status" hidden>No matching region.</p>
                @endif
                <div class="choices">
                    @foreach(($key==='status'?['open'=>'Open','upcoming'=>'Upcoming','closed'=>'Closed','unknown'=>'Unknown']:$options[$key]) as $id=>$name)
                        <label><input type="checkbox" name="{{ $key }}[]" value="{{ $id }}" @checked(in_array($id,$filters[$key]??[]))>{{ $key==='regions'?\App\Catalog\StudyOptions::region($name):$name }}</label>
                    @endforeach
                </div>
            </details>
        @endforeach
        <details name="filter-group">
            <summary>More filters<span class="selection-count"></span><x-icon name="caret-down" size="16"/></summary>
            <div class="stack extra-filters">
                @foreach(['provider'=>'Provider','cycle'=>'Academic year','by'=>'Deadline by'] as $key=>$label)
                    <x-field :name="$key" :label="$label" :value="$filters[$key]??''" :type="$key==='by'?'date':'text'"/>
                @endforeach
            </div>
        </details>
    </div>
    <div class="filter-actions">
        <a href="/search">Reset</a><x-button secondary data-dismiss>Cancel</x-button>
        <x-button type="submit">Apply filters</x-button>
    </div>
</aside></div>
<dialog id="filters" aria-label="Filter scholarships"></dialog>
<section class="stack results">
@if(! request()->attributes->has('betaGuest') && auth()->user()?->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
<p class="muted">Compare your study profile with published criteria. Only the provider can confirm eligibility.</p>
<a class="row" href="/search?matches=1"><x-icon name="user-circle"/>Potential matches for my study profile</a>
@endif
<div class="row spread">
<h2 aria-live="polite">Search results ({{ $items->total() }})</h2>
<x-button secondary class="filter-toggle" data-dialog="filters"><x-icon name="sliders-horizontal" size="16"/>Filters</x-button>
<select name="sort" aria-label="Sort results">@if(config('discovery.official'))<option value="" @selected(empty($filters['sort']))>Open first</option>@endif
@foreach(['newest'=>'Newest','deadline'=>'Nearest deadline','relevance'=>'Relevance','updated'=>'Recently updated'] as $key=>$label)
<option value="{{ $key }}" @selected(($filters['sort']??'')===$key)>{{ $label }}</option>@endforeach</select>
</div>
@if(!app()->environment('staging') && !request()->attributes->has('betaGuest'))
<template id="public-card">
    <x-listing type="Foundation" title="" provider="" category="" summary="" deadline="" details="/search"/>
    @foreach($options['type'] as $id=>$name)<span data-type="{{ $id }}"><x-provider-icon :type="$name" size="20"/></span>@endforeach
</template>
@endif
@forelse($items as $item)
<x-listing :type="$item->provider_type" :title="$item->title" :provider="$item->provider" :category="strtoupper($item->provider_type).' · '.ucfirst($item->availability)" :summary="$item->summary" :deadline="$item->deadline??'Not confirmed'" :details="route('details',['slug'=>$item->slug]+$filters)"/>
@empty
@if(config('discovery.official') && $openOnly)
<article><h3>No verified openings match your filters</h3><p>Check provider pages for new announcements or browse previous scholarship cycles.</p>
<a href="/search">All scholarships</a></article>
@else
<article><h3>No matching scholarships</h3>
@if(filled($filters['q']??null) && !empty($filters['status']))
<p>No results for “{{ $filters['q'] }}” with the selected status.</p>
<p><a href="{{ route('search',array_diff_key($filters,array_flip(['q','page']))) }}">Remove keyword and keep filters</a></p>
@else
<p>Try another keyword or clear your filters.</p>
@endif
<a href="/search">Clear filters</a></article>
@endif
@endforelse
@if($items->hasPages())
@php($left=$items->lastPage()-$items->currentPage())
<nav class="catalog-pages" aria-label="Scholarship result pages">
    @if($items->previousPageUrl())<a rel="prev" href="{{ $items->previousPageUrl() }}">Previous</a>@endif
    <span aria-current="page">Page {{ $items->currentPage() }} of {{ $items->lastPage() }}
        <small>{{ $left ? $left.($left===1?' page left':' pages left') : 'Last page' }}</small>
    </span>
    @if($items->nextPageUrl())<a rel="next" href="{{ $items->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
</section>
</div>
@endif
</form>
</div>
</x-site>
