<x-site active="Tracker">
<main class="wrap stack planner">
    <div class="row spread">
        <div><h1>Application tracker</h1><p class="muted">Private to you. Updates here never submit an application.</p></div>
        <x-button data-dialog="new-entry">Add personal scholarship</x-button>
    </div>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <x-dialog id="new-entry" title="Add personal scholarship">
        <p>Only you can see this record. IskoLink does not verify personal entries or open their links.</p>
        <form data-inline class="stack" action="{{ route('tracker.create') }}" method="post">@csrf
            <input type="hidden" name="token" value="{{ Illuminate\Support\Str::uuid() }}">
            @include('tracker-fields',['record'=>null])
            <x-dialog-actions><x-button type="submit">Add to tracker</x-button></x-dialog-actions>
        </form>
    </x-dialog>
    <dl class="tracker-totals">
        @foreach(['all'=>'Tracked','preparing'=>'Preparing','submitted'=>'Submitted','accepted'=>'Accepted','soon'=>'Due in 7 days'] as $key=>$name)
        <div><dt>{{ $name }}</dt><dd>{{ $counts[$key]??0 }}</dd></div>
        @endforeach
    </dl>
    <details class="tracker-options" open>
    <summary>Search, filter and sort · {{ ($states[$filters['status']??'']??'All statuses') }}</summary>
    <form class="tracker-filter" method="get">
        <label>Scholarship or provider<input name="q" type="search" maxlength="120" value="{{ $filters['q']??'' }}"></label>
        <label>Status<select name="status"><option value="">All statuses</option>
        @foreach($states as $key=>$name)<option value="{{ $key }}" @selected(($filters['status']??'')===$key)>{{ $name }}</option>@endforeach
        </select></label>
        <label>Sort by<select name="sort">
        @foreach(['updated'=>'Last updated','deadline'=>'Deadline','title'=>'Scholarship','status'=>'Status','applied_on'=>'Application date'] as $key=>$name)<option value="{{ $key }}" @selected(($filters['sort']??'')===$key)>{{ $name }}</option>@endforeach
        </select></label>
        <div class="row"><x-button type="submit">Apply</x-button><a href="/tracker">Reset</a></div>
    </form>
    </details>
    @if($items->isEmpty())
        <section class="panel stack"><h2>{{ $counts['all']?'No records match these filters':'Start your personal tracker' }}</h2>
        <p>{{ $counts['all']?'Reset your filters to see all records.':'Add a scholarship from Explore or record one you found elsewhere.' }}</p>
        <a href="{{ $counts['all']?'/tracker':'/search' }}">{{ $counts['all']?'View all records':'Explore scholarships' }}</a></section>
    @else
    <table class="applications" aria-label="Personal applications">
        <thead><tr><th>Scholarship</th><th>Deadline</th><th>Applied</th><th>Status</th><th>Checklist</th><th>Notes</th><th>Updated</th><th>Actions</th></tr></thead>
        <tbody>
        @foreach($items as $record)
            @php($id=$record->key)
            <tr id="entry-{{ $id }}">
                <th scope="row">@if($record->private)<small>Personally added</small>{{ $record->title }}@else<a href="{{ route('details',$record->slug) }}">{{ $record->title }}</a>@endif
                    <small>{{ $record->provider }}</small>
                </th>
                <td data-col="Deadline">{{ $record->deadline??'Not set' }}</td>
                <td data-col="Applied">{{ $record->applied_on??'Not set' }}</td>
                <td data-col="Status">{{ $states[$record->status] }}</td>
                <td data-col="Checklist"><button type="button" class="progress-link" data-dialog="tasks-{{ $id }}" aria-label="{{ $record->completed }} of {{ $record->total }} · Checklist for {{ $record->title }}">{{ $record->completed }} of {{ $record->total }}
                <progress aria-label="Completed requirements" max="{{ max(1,$record->total) }}" value="{{ $record->completed }}"></progress></button></td>
                <td data-col="Notes">{{ Illuminate\Support\Str::limit($record->notes??'—',46) }}</td>
                <td data-col="Updated">{{ Illuminate\Support\Carbon::parse($record->updated_at)->tz('Asia/Manila')->format('M j, Y') }}</td>
                <td><div class="row"><x-button secondary :data-dialog="'edit-'.$id">Edit</x-button>
                    <x-button secondary :data-dialog="'remove-'.$id" aria-label="Remove {{ $record->title }}"><x-icon name="x" size="16"/></x-button></div>
                    @include('tracker-dialogs')
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
    <div class="row">@if($page>1)<a href="{{ request()->fullUrlWithQuery(['record'=>null,'page'=>$page-1]) }}">Previous</a>@endif
    @if($more)<a href="{{ request()->fullUrlWithQuery(['record'=>null,'page'=>$page+1]) }}">Next</a>@endif</div>
    <p class="muted">Reminders appear in Notifications for interested and preparing applications. Deadlines use Philippine time. Completing a checklist does not change your application status.</p>
</main>
</x-site>
