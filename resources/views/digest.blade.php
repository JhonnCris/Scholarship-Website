<x-site active="Profile"><main class="wrap recommendations stack">
<a href="{{ route('inbox') }}">Back to notifications</a>
<h1>{{ ucfirst($digest->type) }} scholarship summary</h1>
<p>Updates through {{ substr($digest->deduplication_key,-10) }} at 8 AM Manila time. Currently available listings via this summary ({{ $matches->total() }}).</p>
@forelse($matches as $entry)
<a class="panel" href="{{ route('details',$entry->slug) }}">{{ $entry->title }}</a>
@empty<p>No listings from this summary are currently available.</p>@endforelse
@if($matches->previousPageUrl())<a href="{{ $matches->previousPageUrl() }}">Previous</a>@endif
@if($matches->nextPageUrl())<a href="{{ $matches->nextPageUrl() }}">Next</a>@endif
</main></x-site>
