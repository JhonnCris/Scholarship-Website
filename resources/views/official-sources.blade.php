<section class="sheet">
<div class="sheet-head"><h2><x-icon name="compass"/>New discoveries</h2>
<a class="desk-link" href="/admin/reviews">Verification queue <x-icon name="arrow-right" size="17"/></a></div>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@forelse(\App\Discovery\FeedInbox::pending()->orderByDesc('snap.id')->limit(20)->get(['snap.id','snap.passage','p.name']) as $lead)
@php
    $entry = json_decode($lead->passage, true);
    $expired = $entry['deadline'] && $entry['deadline'] < now('Asia/Manila')->toDateString();
@endphp
<article class="panel stack">
    <h2>{{ $entry['name'] }}</h2>
    <p>{{ $lead->name }} · {{ $entry['url'] }}</p>
    <p>{{ $entry['description'] }}</p>
    <p>Reported deadline {{ $entry['deadline'] ?? 'unknown' }}. Verify the provider and terms before review.</p>
    @if($entry['risk'] || $expired)<p role="alert">{{ $expired ? 'Expired' : 'Suspicious request detected' }}. Import blocked.</p>@endif
    @if(auth()->user()->hasPermission('approve-trust-change'))
    <form method="post" action="/admin/sources/feed/{{ $lead->id }}" class="stack">@csrf
        <label><input type="checkbox" name="confirm" value="1" required> I checked the source and confirm this decision. Deleting removes the lead from review and retains the audit record.</label>
        <div class="row">
        @unless($entry['risk'] || $expired)<x-button type="submit" name="decision" value="accept">Send to verification</x-button>@endunless
        <x-button type="submit" name="decision" value="reject" secondary>Reject</x-button>
        <x-button type="submit" name="decision" value="delete" secondary>Delete from queue</x-button>
        </div>
    </form>
    @endif
</article>
@empty
<div class="inbox-note"><x-icon name="check" size="22"/><div><strong>No new announcements to review.</strong>
<p>New discoveries stay private until you verify and publish them.</p></div></div>
@endforelse
</section>
<section class="sheet folds">
@php
    $eligible=\App\Discovery\OfficialCalls::eligible();
@endphp
@if($ownerSources?->isNotEmpty())
<details class="stack">
<summary><x-icon name="bank" size="21"/>Catalog sources and retrieval permissions</summary>
<p>Only register a feed if its provider permits retrieval at this exact address. The permission ends on the date entered or earlier if trust expires. Each discovery still needs administrator approval.</p>
@foreach($ownerSources as $source)
<details>
    <summary>{{ $source->name }} · {{ $source->approval }} · #{{ $source->id }}</summary>
    <p>{{ $source->official_url }}</p>
    @if($source->approval==='approved' && $source->provider_status==='approved')
        @if($source->proposal && now()->lt($source->expires_at))
            <p>{{ $source->permission_evidence }} · {{ $source->method }} · {{ $source->interval_minutes }} min · Expires {{ $source->expires_at }}</p>
            @if(!$source->approved_at && auth()->user()->hasPermission('approve-trust-change'))
            <form method="post" class="stack">@csrf
                <input type="hidden" name="id" value="{{ $source->id }}"><input type="hidden" name="proposal" value="{{ $source->proposal }}">
                <label class="row"><input type="checkbox" name="confirm" value="1" required>I verified the permitted URL, format, interval and expiry.</label>
                <x-button type="submit" name="action" value="approve">Authorize collection</x-button>
            </form>
            @elseif($source->approved_at)
                @if(config('discovery.collection_enabled') && auth()->user()->hasPermission('run-discovery'))
                <form method="post" action="{{ route('replay',$source->id) }}">@csrf<input type="hidden" name="fetch" value="1"><x-button type="submit" name="confirm" value="1">Collect approved source</x-button></form>
                @else<p>Retrieval is disabled or unavailable.</p>@endif
            @endif
        @else
        <form method="post" class="stack">@csrf
            <input type="hidden" name="id" value="{{ $source->id }}"><input type="hidden" name="access_mode" value="fetch">
            <label>Evidence of automated retrieval permission<textarea name="evidence" required minlength="25" maxlength="3000"></textarea></label>
            <label>Format<select name="method"><option value="structured">Structured feed</option><option value="html">HTML</option><option value="rss">RSS</option></select></label>
            <label>Interval in minutes<input type="number" name="interval" value="1440" min="60" max="43200" required></label>
            <label>Stop before this date (Manila time, maximum 30 days)<input type="date" name="expires" required></label>
            <label class="row"><input type="checkbox" name="confirm" value="1" required>I confirmed the provider permits this retrieval.</label>
            <x-button type="submit" name="action" value="request">Record retrieval permission</x-button>
        </form>
        @endif
        <form method="post" class="stack">@csrf<input type="hidden" name="id" value="{{ $source->id }}">
            <label>Suspension reason<textarea name="evidence" required minlength="12" maxlength="3000"></textarea></label>
            <label>Scope<select name="action"><option value="suspend">This source</option><option value="provider">Entire provider</option></select></label>
            <label class="row"><input type="checkbox" name="confirm" value="1" required>Hide related listings immediately</label>
            <x-button type="submit" secondary>Suspend</x-button>
        </form>
    @endif
</details>
@endforeach
@if($ownerSources->previousPageUrl())<a href="{{ $ownerSources->previousPageUrl() }}">Previous sources</a>@endif
@if($ownerSources->nextPageUrl())<a href="{{ $ownerSources->nextPageUrl() }}">Next sources</a>@endif
</details>
@endif
<details class="research">
    <summary><x-icon name="book-open" size="21"/>Additional research · {{ count(config('research_leads.records')) }} original records</summary>
    <p>Manual checks on {{ config('research_leads.checked') }}. Dates reflect the cited pages on that day. These notes record the original check. Current status may have changed.</p>
    <p>Check the latest notice, reuse terms, application instructions, costs and exact destinations. Resolve missing dates and documents before proposing any source.</p>
    <label>Find a research record<input type="search" data-research-filter placeholder="Program, provider, location or ID"></label>
    <p role="status" data-research-count></p>
    @foreach(collect(config('research_leads.records'))->groupBy(0,true) as $status=>$records)
    <details>
        <summary>{{ $status }} at review · {{ count($records) }}</summary>
        @foreach($records as $recordId=>[$state,$refs,$provider,$program,$period,$date,$facts,$hold,$level,$destination])
        <details data-research-record>
            <summary>{{ $recordId }} · {{ $program }} · {{ $provider }}</summary>
            <p>{{ $period }} · Source date {{ $date }}</p>
            <p>{{ $level }} · {{ $facts }}</p>
            <p>Application route · {{ $destination }}. No destination clearance.</p>
            <p>Initial research notes</p>
            <p><strong>{{ in_array(config('initial_scholarships.'.$recordId.'.url',\App\Discovery\InitialCatalog::supplement()[$recordId]['url']??null),$initialUrls,true)?'Original review note':'On hold' }}</strong> · {{ $hold }}</p>
            @if(str_starts_with($hold,'Fee hold'))<p>The application process mentions a fee. Keep blocked. Check admissions requirements and scholarship exam separately.</p>@endif
            @if($hold==='City extension')<p>The April 30 city update extended the April 30 cutoff to May 7. Check residency, income, character and grade evidence for the specific track.</p>@endif
            @if($hold==='Embassy submission')<p>Physical submission only. Confirm benefits and track documents. Age measured on April 1, 2027.</p>@endif
            @foreach(explode(' ',$refs) as $ref)
                <p class="muted">{{ $ref }} · {{ config('research_leads.sources.'.$ref) }}</p>
            @endforeach
        </details>
        @endforeach
    </details>
    @endforeach
</details>
</section>
<section class="sheet folds" data-directory>
<div class="sheet-head">
<h2>Scholarship programs <span class="tag" aria-live="polite" data-total>{{ count(config('official_calls')) }}</span></h2>
<label hidden data-search><x-icon name="magnifying-glass" size="19"/><input type="search" placeholder="Search program or provider" aria-label="Search program or provider"></label>
</div>
<p hidden data-no-results>No programs found. Try another name or provider.</p>
@foreach(config('official_calls') as $key=>$call)
    @php
        $row=$items->first(fn($item)=>$item->registry_key==='official-'.$key && $item->official_url===$call['url']);
        $active=$row?->proposal && now()->lt($row->expires_at);
        $closed=isset($call['deadline_at']) ? now()->gte($call['deadline_at']) : (isset($call['deadline']) && $call['deadline'] < now('Asia/Manila')->toDateString());
        $window=($call['opens']??'') > now('Asia/Manila')->toDateString()?'Upcoming':(isset($call['opens']) || ($call['confirmed_open']??false)?'Open':'Check application status');
    @endphp
    <details class="stack program">
        <summary><span>{{ $call['title'] }} <small>{{ $call['provider'] }}</small></span>
            <span class="tag" data-tone="{{ $closed?'closed':strtolower($window) }}">{{ $closed?'Closed':($window==='Check application status'?'Check dates':$window) }}</span></summary>
        <div>
            <p class="muted">{{ $call['area'] }} · {{ $call['cycle'] }}</p>
        </div>
        @if(isset($eligible[$key]))
            <strong>{{ $closed?'Closed':$window }} · Deadline {{ $call['deadline'] }}@isset($call['deadline_at']) {{ \Illuminate\Support\Carbon::parse($call['deadline_at'])->tz('Asia/Manila')->format('H:i') }} PHT @endisset</strong>
            <p>{{ $call['benefits'] }}</p>
        @endif
        <p>{{ $call['eligibility'] }}</p>
        <p class="muted">Research check · December 21, 2026. Confirm requirements, costs and destination before submission.</p>
        @if(isset($call['opens']))<p>Opening date · {{ $call['opens'] }}</p>@endif
        @isset($call['instructions'])<p>Application route · {{ $call['instructions'] }}</p>@endisset
        <p class="muted">{{ $call['terms'] }}</p>
        @if(in_array($call['url'],$initialUrls,true))
            <p>Already imported. <a href="/admin/reviews?state=published">Review the catalog</a></p>
        @elseif(!isset($eligible[$key]))
            <strong>On hold · {{ parse_url($call['url'],PHP_URL_HOST) }}</strong>
        @else
            <p class="muted">{{ $call['url'] }}</p>
            @if($row && in_array($row->approval,['suspended','revoked']))
                <p>Source suspended or revoked.</p>
            @elseif(!$active)
                <details><summary>Record source evidence</summary>
                <form method="post" class="stack" action="{{ route('sources.official',$key) }}">@csrf
                    <input type="hidden" name="version" value="{{ \App\Discovery\OfficialCalls::version($call) }}">
                    <label>Official reference, permitted uses and limits<textarea name="evidence" minlength="25" maxlength="2500" required></textarea></label>
                    <label>Stop using before this date (Manila time, maximum 30 days)<input type="date" name="expires" required></label>
                    <label class="row"><input type="checkbox" name="permission" required value="1">I verified the source and applicable use limits. Only original factual summaries may be shared.</label>
                    <label class="row"><input type="checkbox" name="confirm" required value="1">I verified the provider, announcement and cycle.</label>
                    <x-button type="submit" name="action" value="propose">Record evidence</x-button>
                </form></details>
            @else
                <p>Evidence · {{ \Illuminate\Support\Str::after($row->permission_evidence,"\n") }}</p>
                <p>Review expires {{ $row->expires_at }}</p>
                @if(!$row->approved_at)
                    @if(auth()->user()->hasPermission('approve-trust-change'))
                        <form method="post" class="stack">@csrf
                        <input type="hidden" name="id" value="{{ $row->id }}"><input type="hidden" name="proposal" value="{{ $row->proposal }}">
                        <label class="row"><input type="checkbox" name="confirm" value="1" required>I verified identity, source, permitted use, link safety and validity dates.</label>
                        <x-button type="submit" name="action" value="approve">Approve source only</x-button></form>
                    @endif
                @else
                    <form method="post" class="stack" action="{{ route('sources.official',$key) }}">@csrf
                        <input type="hidden" name="version" value="{{ \App\Discovery\OfficialCalls::version($call) }}">
                        <input type="hidden" name="proposal" value="{{ $row->proposal }}">
                        <label>Source section and evidence supporting this cycle and deadline<textarea name="evidence" minlength="25" maxlength="2500" required></textarea></label>
                        <label class="row"><input type="checkbox" name="confirm" value="1" required>I checked the current announcement, including any extensions. The listing will remain hidden until approved.</label>
                        <x-button type="submit" name="action" value="submit">Send to verification queue</x-button>
                    </form>
                    <details><summary>Suspend this source</summary>
                    <form method="post" class="stack">@csrf<input type="hidden" name="id" value="{{ $row->id }}">
                    <label>Reason<textarea name="evidence" minlength="12" required></textarea></label>
                    <label class="row"><input type="checkbox" name="confirm" value="1" required>Hide related listings immediately</label>
                    <x-button type="submit" name="action" value="suspend">Suspend source</x-button></form></details>
                @endif
            @endif
        @endif
    </details>
@endforeach
</section>
