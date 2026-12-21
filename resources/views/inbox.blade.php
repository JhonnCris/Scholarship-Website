<x-site active="Notifications">
<main class="wrap inbox">
    <h1>Notifications</h1>
    @if(session('preference_status'))<x-state>{{ session('preference_status') }}</x-state>@endif
    <details class="panel" @if($errors->has('updates')) open @endif>
        <summary>Notification preferences</summary>
        <form class="stack" method="post" action="/notifications/preferences">
            @csrf
            <label>Scholarship updates in this inbox
                <select name="updates">
                    <option value="1" @selected($updates)>As changes happen</option>
                    <option value="0" @selected(!$updates)>Off</option>
                </select>
            </label>
            @error('updates')<x-state type="error">{{ $message }}</x-state>@enderror
            <p>Safety notices and tracker reminders remain available. This setting does not send email.</p>
            <x-button type="submit" secondary>Save preferences</x-button>
        </form>
    </details>
    <p class="inbox-count" role="status"><span data-total>{{ $count }}</span> unread · Notifications persist across sessions.</p>

    @foreach($reminders as $reminder)
        <article class="panel"><h2>Deadline approaching</h2><p>{{ $reminder->title }} · {{ $reminder->deadline }} @if($reminder->private) · Personal entry @endif</p><a href="/tracker?record={{ $reminder->key }}#entry-{{ $reminder->key }}">Review application</a></article>
    @endforeach
    @forelse($items as $notice)
        @php
            $kind = $types[$notice->type] ?? 'Notification';
            $urgent = in_array($notice->type, ['unsafe', 'removal', 'withdrawal', 'safety'], true);
            $when = Illuminate\Support\Carbon::parse($notice->created_at)->tz('Asia/Manila');
            $label = $notice->read_at ? 'Read' : 'New';
            $toggle = $notice->read_at ? 'Mark unread' : 'Mark as read';
            $context = $kind.' · '.($notice->title ?? 'Scholarship unavailable');
        @endphp
        <article aria-labelledby="notice-{{ $notice->id }}">
            <div>
                <h2 id="notice-{{ $notice->id }}">{{ $kind }}</h2>
                <p>{{ $notice->title ?? 'Scholarship unavailable' }} · <time datetime="{{ $when->toIso8601String() }}" title="{{ $when->format('M j, Y g:i A') }} PHT">{{ $when->diffForHumans() }}</time></p>
                @if($urgent)<p>Do not use previously saved application links. Check the current listing before taking action.</p>@endif
            </div>
            <form method="post" class="row">@csrf
                <input type="hidden" name="id" value="{{ $notice->id }}">
                @if($urgent)<span class="badge">Security</span>@endif
                <button class="badge" type="submit" name="state" value="{{ $notice->read_at?'unread':'read' }}"
                    title="{{ $toggle }}" aria-label="{{ $label }} · {{ $toggle }} · {{ $context }}">{{ $label }}</button>
            </form>
            @if($notice->slug)
                <a class="notice-link" aria-label="View details · {{ $context }}"
                   href="{{ route('details',$notice->slug) }}">
                    <span>View details</span><x-icon name="arrow-right"/>
                </a>
            @endif
        </article>
    @empty
        <p>No notifications here yet.</p>
    @endforelse

    @if($items->hasPages())
        <nav aria-label="Notification pages">
            @if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
            @if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
        </nav>
    @endif
    <div class="row inbox-actions">
        @if($count)
            <form method="post">@csrf<x-button type="submit" name="state" value="all">Mark all read</x-button></form>
        @endif
        @if($items->isNotEmpty() || $filter)
            <details @if($filter) open @endif>
                <summary>Filter notifications</summary>
                <form method="get" class="row">
                    <label>Category <select name="category">
                        <option value="">All</option>
                        @foreach($types as $k=>$name)<option value="{{ $k }}" @selected($filter===$k)>{{ $name }}</option>@endforeach
                    </select></label>
                    <x-button type="submit" secondary>Filter</x-button>
                </form>
            </details>
        @endif
    </div>
</main>
</x-site>
