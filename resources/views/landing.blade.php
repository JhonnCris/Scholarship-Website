<x-site active="Home">
<div role="main" class="landing">
    <section class="campus">
        <img src="/campus.webp" width="1536" height="1024" alt="" fetchpriority="high">
        <div class="wrap">
            <div class="welcome-copy">
                <p class="eyebrow"><x-icon name="map-pin" size="20"/>For students in the Philippines</p>
                <h1>Find a scholarship<br><span>that fits you.</span></h1>
                <p class="lead">Compare scholarships from verified sources and track your applications in one place.</p>
                <form class="searchbox" role="search" action="/search" method="get">
                    <x-search :value="$filters['q']??''" maxlength="150"/>
                    <x-button type="submit">Search</x-button>
                </form>
                <a href="/search" class="browse-link">Browse all scholarships <x-icon name="arrow-right" size="20"/></a>
            </div>
        </div>
    </section>
    <section class="guide" aria-label="How IskoLink works">
        <div class="wrap">
            <div><x-icon name="seal-check"/><div><h2>Check the source</h2><p>See who offers each scholarship and when it was last verified.</p></div></div>
            <div><x-icon name="bookmark-simple"/><div><h2>Save your shortlist</h2><p>Bookmark opportunities to revisit benefits and eligibility rules.</p></div></div>
            <div><x-icon name="clipboard-text"/><div><h2>Track applications</h2><p>Check off documents, set reminders, and follow your progress.</p></div></div>
        </div>
    </section>
    <section class="wrap providers">
        <h2>Browse by provider</h2>
        <div class="provider-links">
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
    <section class="wrap latest">
        <div class="row spread">
            <h2>Latest opportunities</h2>
            <a class="browse-link" href="/search?status[]=open&amp;sort=deadline">Open applications <x-icon name="arrow-right" size="16"/></a>
        </div>
        <div class="recent-list">
            @forelse($items as $item)
                <x-listing :type="$item->provider_type" :title="$item->title" :provider="$item->provider" :category="strtoupper($item->provider_type).' · '.ucfirst($item->availability)" :summary="$item->summary" :deadline="$item->deadline??'Not confirmed'" :details="route('details',['slug'=>$item->slug]+$filters)"/>
            @empty
                <p>No verified announcements are currently available.</p>
            @endforelse
        </div>
    </section>
</div>
</x-site>
