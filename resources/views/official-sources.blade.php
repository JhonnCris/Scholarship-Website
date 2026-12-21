<p>Research only. These drafts are private until two administrators have reviewed the source and the listing has passed publication checks.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@php
    $eligible=\App\Discovery\OfficialCalls::eligible();
@endphp
<details class="panel research">
    <summary>Additional research · {{ count(config('research_leads.records')) }} on hold</summary>
    <p>Manual checks on {{ config('research_leads.checked') }}. Dates reflect the cited pages on that day. No reuse or publication approval. Addresses are evidence only.</p>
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
            <p>Reuse permission unconfirmed · Independent review pending</p>
            <p><strong>On hold</strong> · {{ $hold }}</p>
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
@foreach(config('official_calls') as $key=>$call)
    @php
        $row=$items->first(fn($item)=>$item->registry_key==='official-'.$key && $item->official_url===$call['url']);
        $active=$row?->proposal && now()->lt($row->expires_at);
        $closed=isset($call['deadline']) && $call['deadline'] < now('Asia/Manila')->toDateString();
    @endphp
    <article class="panel stack">
        <div>
            <p class="muted">{{ $call['area'] }} · {{ $call['cycle'] }}</p>
            <h2>{{ $call['title'] }}</h2>
            <p>{{ $call['provider'] }}</p>
        </div>
        @if(isset($eligible[$key]))
            <strong>{{ $closed?'Closed':(($call['opens']??'') > now('Asia/Manila')->toDateString()?'Upcoming':'Check application status') }} · Deadline {{ $call['deadline'] }}</strong>
            <p>{{ $call['benefits'] }}</p>
        @endif
        <p>{{ $call['eligibility'] }}</p>
        <p class="muted">Research check · December 21, 2026. Confirm requirements, costs and destination before submission.</p>
        @if(isset($call['opens']))<p>Opening date · {{ $call['opens'] }}</p>@endif
        @isset($call['instructions'])<p>Application route · {{ $call['instructions'] }}</p>@endisset
        <p class="muted">{{ $call['terms'] }}</p>
        @if(!isset($eligible[$key]))
            <strong>On hold · {{ parse_url($call['url'],PHP_URL_HOST) }}</strong>
        @else
            <p class="muted">{{ $call['url'] }}</p>
            @if($row && in_array($row->approval,['suspended','revoked']))
                <p>Source suspended or revoked.</p>
            @elseif(!$active)
                <details><summary>Propose source for independent review</summary>
                <form method="post" class="stack" action="{{ route('sources.official',$key) }}">@csrf
                    <input type="hidden" name="version" value="{{ \App\Discovery\OfficialCalls::version($call) }}">
                    <label>Permission reference, permitted uses and limits<textarea name="evidence" minlength="25" maxlength="2500" required></textarea></label>
                    <label>Stop using before this date (Manila time, maximum 30 days)<input type="date" name="expires" required></label>
                    <label class="row"><input type="checkbox" name="permission" required value="1">I verified permission to retain evidence, share this summary and check the exact source address.</label>
                    <label class="row"><input type="checkbox" name="confirm" required value="1">I verified the provider, announcement and cycle.</label>
                    <x-button type="submit" name="action" value="propose">Request approval</x-button>
                </form></details>
            @else
                <p>Evidence · {{ \Illuminate\Support\Str::after($row->permission_evidence,"\n") }}</p>
                <p>Review expires {{ $row->expires_at }}</p>
                @if(!$row->approved_at)
                    @if($row->requested_by===auth()->id())
                        <p>Awaiting another administrator’s approval.</p>
                    @else
                        <form method="post" class="stack">@csrf
                        <input type="hidden" name="id" value="{{ $row->id }}"><input type="hidden" name="proposal" value="{{ $row->proposal }}">
                        <label class="row"><input type="checkbox" name="confirm" value="1" required>I independently verified identity, source, reuse rights, link check and validity dates.</label>
                        <x-button type="submit" name="action" value="approve">Approve source only</x-button></form>
                    @endif
                @else
                    <form method="post" class="stack" action="{{ route('sources.official',$key) }}">@csrf
                        <input type="hidden" name="version" value="{{ \App\Discovery\OfficialCalls::version($call) }}">
                        <input type="hidden" name="proposal" value="{{ $row->proposal }}">
                        <label>Source section and evidence supporting this cycle and deadline<textarea name="evidence" minlength="25" maxlength="2500" required></textarea></label>
                        <label class="row"><input type="checkbox" name="confirm" value="1" required>I checked the current announcement, including any extensions. A different administrator must verify this listing.</label>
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
    </article>
@endforeach
