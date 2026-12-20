<x-site :active="$tracking?'Tracker':'Saved'">
<main class="wrap stack recommendations">
<h1>{{ $tracking?'Application tracker':'Saved scholarships' }}</h1>
@if($tracking)<p>These are your personal records. Apply directly with the provider.</p>@endif
@if(session('added'))
<dialog id="inbox" aria-labelledby="result"><div class="dialog-heading success"><x-icon name="check"/><h2 id="result">Added to tracker</h2></div><form method="dialog" class="dialog-actions"><x-button type="submit" autofocus>Done</x-button></form></dialog>
@endif
@forelse($items as $item)
<article class="panel stack">
@if($item->slug)
<h2><a href="{{ route('details',$item->slug) }}">{{ $item->title }}</a></h2>
<p>{{ $item->provider }} · {{ ucfirst($item->availability) }}</p>
@else<h2>Scholarship no longer available</h2>@endif
@if($tracking)
<form method="post" class="stack" action="{{ route('tracker.update',$item->id) }}">@csrf
<a href="{{ route('planner',$item->id) }}">Checklist and reminders</a>
<label>Personal status<select name="status">
@foreach($statuses as $value=>$label)<option value="{{ $value }}" @selected($value===$item->status)>{{ $label }}</option>@endforeach
</select></label>
<x-button type="submit">Update status</x-button>
</form>
@else
@include('library-actions',['saved'=>true])
@endif
</article>
@empty<p>{{ $tracking?'No applications tracked yet.':'No saved scholarships yet.' }} <a href="/search">Explore scholarships</a></p>
@endforelse
<div class="row">
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
</div>
</main></x-site>
