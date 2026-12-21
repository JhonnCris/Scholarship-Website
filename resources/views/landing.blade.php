<x-site active="Home">
<div role="main" class="landing">
    <section class="campus">
        <img src="/campus.webp" width="1536" height="1024" alt="" fetchpriority="high">
        <div class="wrap">
            <div class="welcome-copy">
                <p class="eyebrow"><x-icon name="map-pin" size="20"/>For students in the Philippines</p>
                <h1>Find a scholarship<br><span>that fits you.</span></h1>
                <p class="lead">Explore official scholarship pages from government agencies, universities and foundations across the Philippines.</p>
                <form class="searchbox" role="search" action="/search" method="get">
                    <x-search :value="$filters['q']??''" maxlength="150"/>
                    <x-button type="submit">Search</x-button>
                </form>
                <a href="/search" class="browse-link">{{ config('discovery.official')?'Browse scholarships':'Browse scholarship sources' }} <x-icon name="arrow-right" size="20"/></a>
            </div>
        </div>
    </section>
    <section class="guide" aria-label="How IskoLink works">
        <div class="wrap">
            <div><x-icon name="seal-check"/><div><h2>Check the source</h2><p>Check the provider’s website before sharing any information.</p></div></div>
            <div><x-icon name="bookmark-simple"/><div><h2>Save your shortlist</h2><p>Save pages to revisit when you’re ready to compare requirements.</p></div></div>
            <div><x-icon name="calendar-blank"/><div><h2>Check deadlines</h2><p>Confirm opening dates and deadlines with each provider.</p></div></div>
        </div>
    </section>
    <section class="wrap providers">
        <h2>Browse by provider</h2>
        @if(config('discovery.official') && !request()->attributes->has('betaGuest'))<p><a href="/providers">View official provider pages</a></p>@endif
        <div @class(['provider-links','directory-types'=>isset($pages)])>
            @foreach($options['type'] as $id=>$name)
                <a href="{{ route('search',['type'=>[$id]]) }}">
                    <x-provider-icon :type="$name"/>
                    {{ match($name) {
                        'Government agency' => 'Government',
                        'Educational institution' => 'Universities & schools',
                        'Foundation' => 'Foundations',
                        'Private organization' => 'Private organizations',
                        default => $name,
                    } }}
                    <x-icon name="arrow-right" size="16"/>
                </a>
            @endforeach
        </div>
    </section>
    @isset($pages)
    <section class="wrap latest directory-body">
        <div class="row spread">
            <h2>Official scholarship pages</h2>
            <a class="browse-link" href="/search">See all {{ $pages->count() }} pages <x-icon name="arrow-right" size="16"/></a>
        </div>
        <p class="muted">Visit the provider for current openings and eligibility. These links do not confirm application availability.</p>
        @include('provider-pages',['pages'=>$pages->take(3)])
    </section>
    @else
    <section class="wrap latest">
        <div class="row spread">
            <h2>Latest opportunities</h2>
            <a class="browse-link" href="/search?status[]=open&amp;sort=deadline">Open applications <x-icon name="arrow-right" size="16"/></a>
        </div>
        <div class="recent-list">
            @forelse($items as $item)
                <x-listing :type="$item->provider_type" :title="$item->title" :provider="$item->provider" :category="strtoupper($item->provider_type).' · '.ucfirst($item->availability)" :summary="$item->summary" :deadline="$item->deadline??'Not confirmed'" :details="route('details',['slug'=>$item->slug]+$filters)"/>
            @empty
                <p>No verified announcements are currently available. @if(config('discovery.official') && !request()->attributes->has('betaGuest'))<a href="/providers">Browse official pages</a>@endif</p>
            @endforelse
        </div>
    </section>
    @endisset
</div>
</x-site>
