<x-site :active="($filters['status']??[])===['open']?'Open now':'Explore'">
<div class="wrap detail-page" role="main">
    <a class="browse-link" href="{{ route('search',$filters) }}"><x-icon name="arrow-left" size="20"/>Back to scholarships</a>
    <div class="detail-grid">
        <article class="panel award">
            <div class="award-heading">
                <p class="eyebrow"><x-provider-icon :type="$item->provider_type" size="20"/>{{ $item->provider_type }} · {{ $item->cycle }}</p>
                <h1>{{ $item->title }}</h1>
                <p class="muted">{{ $item->provider }}</p>
            </div>
            <div class="row spread award-actions">
                <p class="row"><x-icon name="calendar-blank" size="20"/><span>{{ ucfirst($item->availability) }} · Deadline {{ $item->deadline_at ? Illuminate\Support\Carbon::parse($item->deadline_at)->tz('Asia/Manila')->format('M j, Y H:i').' PHT' : ($item->deadline ? Illuminate\Support\Carbon::parse($item->deadline)->format('M j, Y') : 'not confirmed') }}</span></p>
                @include('library-actions')
            </div>
            <section>
                <h2>Overview</h2>
                <p>{{ $item->description??'Not specified by the provider.' }}</p>
            </section>
            <div class="award-facts">
                <section><h2><x-icon name="wallet" size="20"/>Benefits</h2><p>{{ $item->benefits??'Not specified by the provider.' }}</p></section>
                <section><h2><x-icon name="graduation-cap" size="20"/>Eligibility</h2><p>{{ $item->eligibility??'Not specified by the provider.' }}</p></section>
            </div>
            @php($labels=['yes'=>'Condition satisfied','no'=>'Condition not satisfied','unknown'=>'Insufficient information','clarify'=>'Requires provider clarification'])
            <section class="notice">
                <h2>Eligibility assessment</h2>
                <p>{{ $assessment==='yes'?'Potential match':$labels[$assessment] }}. The provider makes the final decision.</p>
                @foreach($reasons as [$reason,$state])<p>{{ $reason }} — {{ $labels[$state] }}</p>@endforeach
            </section>
            <section>
                <h2>Required documents</h2>
                @forelse($requirements as $requirement)<p class="row"><x-icon name="list-checks" size="20"/>{{ $requirement }}</p>
                @empty<p>Check the original announcement for requirements.</p>@endforelse
            </section>
            <section>
                <h2>Application process</h2>
                <p>{{ $item->instructions??'Confirm instructions with the provider.' }}</p>
            </section>
            <footer class="muted">Latest revision {{ $item->revision_number }} · Published {{ Illuminate\Support\Carbon::parse($item->published_at)->tz('Asia/Manila')->format('M j, Y H:i').' PHT' }}</footer>
        </article>
        <aside class="panel source-panel" aria-labelledby="source-heading">
            <h2 id="source-heading">Source &amp; application</h2>
            <div class="source-check">
                <x-badge status="verified"/>
                <h3>{{ $item->provider }}</h3>
                <p>{{ $item->method==='human'?'Reviewed by a person':'Automatically verified' }} · {{ Illuminate\Support\Carbon::parse($item->checked_at)->tz('Asia/Manila')->format('M j, Y') }}</p>
            </div>
            @if(!isset($links['source']) && !isset($links['application']) && $item->availability==='open')
                <div class="link-note"><h3>Links unavailable</h3><p>Both the source and application links need a new safety check. Please check back later.</p></div>
            @else
                @foreach(['source'=>'View official source','application'=>'Apply with provider'] as $purpose=>$label)
                @if(isset($links[$purpose]))
                @php($link=$links[$purpose])
                <small>Last successful check · {{ Illuminate\Support\Carbon::parse($link['checked'])->tz('Asia/Manila')->format('M j, Y H:i').' PHT' }}</small>
                <x-button :data-dialog="$purpose">{{ $label }}</x-button>
                <x-dialog :id="$purpose" title="Leaving IskoLink">
                <p>Applications take place on the provider’s website. The destination may change after verification.</p>
                <p class="row"><x-icon name="arrow-square-out"/>{{ $link['host'] }}</p>
                <form method="post" action="{{ route('leave',[$item->slug,$purpose,$link['id']]) }}">@csrf
                <input type="hidden" name="version" value="{{ $link['version'] }}">
                <input type="hidden" name="host" value="{{ $link['host'] }}">
                <x-dialog-actions><x-button type="submit" name="confirm" value="1">Continue to {{ $link['host'] }}</x-button></x-dialog-actions>
                </form></x-dialog>
                @else
                <p>{{ ucfirst($purpose) }} link unavailable. {{ $purpose==='application' && $item->availability!=='open'?'Applications are not confirmed open.':'A current link check is required.' }}</p>
                @endif
                @endforeach
            @endif
            @php($contact=config('discovery.safety_contact'))
            @if(is_string($contact) && filter_var($contact,FILTER_VALIDATE_EMAIL) && !preg_match('/[?#%]/',$contact))
                <a href="mailto:{{ $contact }}?subject={{ rawurlencode('IskoLink listing '.$item->id) }}">Report a suspicious, misleading, fraudulent or expired listing</a>
            @endif
        </aside>
    </div>
</div>
</x-site>
