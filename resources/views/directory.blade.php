<x-site :active="$library?'Saved':'Explore'">
<main class="directory">
    <section class="hero">
        <div class="wrap explore-intro">
            <h1>{{ $library?'Saved provider pages':'Explore scholarships' }}</h1>
            <p>{{ $library?'Revisit your bookmarked pages for the latest announcements.':'Search official scholarship pages by program, provider or location.' }}</p>
            @unless($library)
                <form class="searchbox" role="search" action="/search">
                    @foreach($filters['type']??[] as $id)<input type="hidden" name="type[]" value="{{ $id }}">@endforeach
                    <x-search :value="$filters['q']??''" maxlength="150" placeholder="Davao or OWWA"/>
                    <x-button type="submit">Search</x-button>
                </form>
            @endunless
        </div>
    </section>
    <section class="wrap directory-body">
        @if(session('status'))<p class="profile-success" role="status"><x-icon name="check" size="16"/>{{ session('status') }}</p>@endif
        @unless($library)
            <div class="directory-filters">
                <a href="{{ route('search',request()->only('q')) }}" @if(empty($filters['type'])) aria-current="true" @endif>All providers</a>
                @foreach($options['type'] as $id=>$type)
                    <a href="{{ route('search',['type'=>[$id]]+request()->only('q')) }}" @if(in_array($id,$filters['type']??[])) aria-current="true" @endif><x-provider-icon :type="$type" size="16"/>{{ ['Government agency'=>'Government','Educational institution'=>'Universities','Foundation'=>'Foundations'][$type]??$type }}</a>
                @endforeach
            </div>
        @endunless
        @if($pages->isNotEmpty())
            <div class="row spread">
                <h2>{{ $pages->count() }} official {{ $pages->count()===1?'page':'pages' }}</h2>
                @if(!empty($filters['q']) || !empty($filters['type']))<a href="/search">Clear filters</a>@endif
            </div>
            <p class="muted">Check each provider’s site for current openings, deadlines and eligibility. A link here doesn’t mean applications are open.</p>
            @include('provider-pages')
        @else
            <h2>{{ $library?'No saved pages yet':'No matching provider pages' }}</h2>
            <p>{{ $library?'Save a provider page from Explore to find it here.':'Try a provider name, a shorter keyword or a different location.' }}</p>
            <a class="browse-link" href="/search">Browse all providers <x-icon name="arrow-right" size="16"/></a>
        @endif
    </section>
</main>
</x-site>
