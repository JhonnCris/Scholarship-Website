<x-site active="Explore"><main class="wrap recommendations stack">
<h1>Saved searches</h1>
<a href="/search">Explore scholarships</a>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@forelse($searches as $search)
<article class="panel stack">
<h2>{{ $search->name }}</h2>
<a href="{{ route('search',$search->filters+['editing'=>$search->id]) }}">Run or edit filters</a>
<form class="stack" method="post">@csrf<input type="hidden" name="id" value="{{ $search->id }}">
<label>Search name<input required maxlength="80" name="name" value="{{ $search->name }}"></label>
@include('frequency',['frequency'=>$search->frequency])
<x-button type="submit" name="action" value="settings">Save changes</x-button>
<x-button secondary type="submit" name="action" value="delete" formnovalidate>Delete search</x-button>
</form></article>
@empty<p>No saved searches yet. Apply your filters and select Save search.</p>@endforelse
</main></x-site>
