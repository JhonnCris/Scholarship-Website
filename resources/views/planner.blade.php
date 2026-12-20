<x-site active="Tracker"><main class="wrap recommendations stack">
<a href="/tracker">Back to application tracker</a>
<h1>{{ $item?->title??'Scholarship unavailable' }}</h1>
@if(session('scheduled'))<dialog id="inbox" aria-labelledby="result"><div class="dialog-heading success"><x-icon name="check"/><h2 id="result">Reminder scheduled</h2></div><form method="dialog" class="dialog-actions"><x-button type="submit" autofocus>Done</x-button></form></dialog>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($item)
<section class="panel stack">
<h2>Requirements checklist</h2>
<p>{{ $all->whereNotNull('completed_at')->count() }} of {{ $all->count() }} complete. This does not submit your application.</p>
@foreach(['official'=>$official] as $kind=>$items)
<h3>Provider requirements</h3>
@forelse($items as $row)
@if($row->changed??false)<small>New or changed requirement</small>@endif
<form method="post" class="row spread">@csrf
<input type="hidden" name="label" value="{{ $row->label }}"><input type="hidden" name="revision" value="{{ $item->revision_id }}">
<input type="hidden" name="done" value="{{ $row->completed_at?0:1 }}">
<x-button secondary type="submit" name="action" :value="$kind" :aria-pressed="$row->completed_at?'true':'false'">{{ $row->completed_at?'Completed':'Mark complete' }} · {{ $row->label }}</x-button>
</form>
@empty<p class="muted">No items listed.</p>@endforelse
@endforeach
</section>
@endif
<section class="panel stack"><h2>Reminders</h2><p>Times are in Asia/Manila.</p>
@foreach($pending as $r)
<form class="row spread" method="post">@csrf<input type="hidden" name="reminder" value="{{ $r->id }}">
{{ ucfirst($r->reminder_type) }} · {{ Illuminate\Support\Carbon::parse($r->scheduled_at)->tz('Asia/Manila')->format('M j, Y g:i A') }}
<x-button secondary type="submit" name="action" value="cancel">Cancel reminder</x-button></form>
@endforeach
@if($item && $item->deadline && in_array($item->availability,['open','upcoming']))
<form method="post" class="stack">@csrf
<input type="hidden" name="type" value="deadline">
<label>Remind me at<input name="when" type="datetime-local" required></label>
<p>Scheduling replaces the pending reminder of the same type.</p>
<x-button type="submit" name="action" value="schedule">Schedule reminder</x-button>
</form>@endif
</section></main></x-site>
