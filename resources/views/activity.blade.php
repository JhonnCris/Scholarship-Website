<x-admin title="Collection activity"><main id="content" class="recommendations stack">
<a href="/admin/sources">Trusted sources</a>
<h1>Collection activity</h1>
<p>{{ config('discovery.collection_enabled')?'Authorized retrieval enabled.':'Stored evidence processing only. No outbound requests.' }}</p>
@if(session('status'))<p role="status">Result · {{ session('status') }}</p>@endif
@forelse($items as $item)
<article class="panel stack"><h2>{{ ucfirst($item->outcome??'processing') }}</h2>
<p>{{ $item->reviewed_url }}</p><p>{{ $item->method }} · {{ $item->trigger_type }} · {{ $item->started_at }}</p>
@if($item->passage)<details><summary>Inspect stored evidence</summary>
<x-admin-evidence :passage="Str::limit($item->passage,8000)"/></details>@endif
@if($item->diagnostic)<p>{{ $item->diagnostic }}</p>@endif</article>
@empty<p>No runs recorded.</p>@endforelse
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
</main></x-admin>
