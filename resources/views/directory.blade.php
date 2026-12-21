@php($directoryRoute=config('discovery.directory_only')?'search':'providers')
<x-site :active="$library?'Saved':'Explore'">
<main class="directory">
    <section class="hero">
        <div class="wrap explore-intro">
            <h1>{{ $library?'Saved provider pages':'Official provider pages' }}</h1>
            <p>{{ $library?'Revisit your saved and followed pages for the latest announcements.':'Search official scholarship pages by program, provider or location.' }}</p>
            @unless($library)
                <form class="searchbox" role="search" action="{{ route($directoryRoute) }}">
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
            <details class="mobile-types">
                <summary>Filter by provider · {{ count($filters['type']??[]) ?: 'All' }}</summary>
                <form method="get" action="{{ route($directoryRoute) }}" class="stack">
                    @if(!empty($filters['q']))<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                    <label>Provider type<select name="type[]" data-type-select>
                    <option value="">All providers</option>
                    @foreach($options['type'] as $id=>$type)<option value="{{ $id }}" @selected(in_array($id,$filters['type']??[]))>{{ $type }}</option>@endforeach
                    </select></label>
                    <div class="row"><x-button type="submit">Apply filters</x-button><a href="{{ route($directoryRoute) }}">Reset</a></div>
                </form>
            </details>
            <div class="directory-filters">
                <a href="{{ route($directoryRoute,request()->only('q')) }}" @if(empty($filters['type'])) aria-current="true" @endif>All providers</a>
                @foreach($options['type'] as $id=>$type)
                    <a href="{{ route($directoryRoute,['type'=>[$id]]+request()->only('q')) }}" @if(in_array($id,$filters['type']??[])) aria-current="true" @endif><x-provider-icon :type="$type" size="16"/>{{ ['Government agency'=>'Government','Educational institution'=>'Universities','Foundation'=>'Foundations'][$type]??$type }}</a>
                @endforeach
            </div>
        @endunless
        @if($pages->isNotEmpty())
            <div class="row spread">
                <h2>{{ $pages->count() }} official {{ $pages->count()===1?'page':'pages' }}</h2>
                @if(!empty($filters['q']) || !empty($filters['type']))<a href="{{ route($directoryRoute) }}">Clear filters</a>@endif
            </div>
            <p class="muted">Check each provider’s site for current openings, deadlines and eligibility. A link here doesn’t mean applications are open.</p>
            @include('provider-pages')
        @else
            <h2>{{ $library?'No saved pages yet':'No matching provider pages' }}</h2>
            <p>{{ $library?'Save an official provider page to find it here.':'Try a provider name, a shorter keyword or a different location.' }}</p>
            <a class="browse-link" href="{{ route($directoryRoute) }}">Browse all providers <x-icon name="arrow-right" size="16"/></a>
        @endif
    </section>
</main>
</x-site>
