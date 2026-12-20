<x-site active="Administration">
<main class="wrap recommendations stack"><a href="/admin">Administration</a>
<h1>Scholarship verification</h1>
<nav class="row"><a href="/admin/reviews">Verification queue</a><a href="?state=published">Published</a><a href="?state=removed">Removed or suspended</a></nav>
@forelse($items as $row)
<article class="panel stack"><h2><a href="{{ route('review',$row->id) }}">{{ $row->title }}</a></h2><p>Revision {{ $row->revision_number }}</p></article>
@empty<p>No records in this view.</p>@endforelse
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
</main></x-site>
