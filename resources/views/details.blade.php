<x-site :active="($filters['status']??[])===['open']?'Open now':'Explore'" :page-title="$item->title" :description="\Illuminate\Support\Str::limit($item->provider.' — '.$item->summary, 155)">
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
                <p class="row"><x-icon name="calendar-blank" size="20"/><span>{{ ucfirst($item->availability) }}@if($item->availability==='upcoming' && $item->opens_on) · Opens {{ Illuminate\Support\Carbon::parse($item->opens_on)->format('M j, Y') }}@endif · Deadline {{ $item->deadline_at ? Illuminate\Support\Carbon::parse($item->deadline_at)->tz('Asia/Manila')->format('M j, Y H:i').' PHT' : ($item->deadline ? Illuminate\Support\Carbon::parse($item->deadline)->format('M j, Y') : 'not confirmed') }}</span></p>
                @include('library-actions')
            </div>
            <section>
                <h2>{{ $item->method==='owner' ? 'IskoLink summary' : 'Overview' }}</h2>
                <p>{{ $item->description??'Not specified by the provider.' }}</p>
            </section>
            <div class="award-facts">
                <section><h2><x-icon name="wallet" size="20"/>Benefits</h2><p>{{ $item->benefits??'Not specified by the provider.' }}</p></section>
                <section><h2><x-icon name="graduation-cap" size="20"/>Eligibility</h2><p>{{ $item->eligibility ?: ($item->levelLabel ?: 'Not specified by the provider.') }}</p>
                @unless($item->hasYearRule || config('discovery.official'))<p class="muted">No year-level rule on file. Check the announcement for restrictions.</p>@endunless</section>
            </div>
            @if(config('discovery.official') && $item->availability==='closed')
            <section class="notice"><h2>Applications closed</h2><p>This cycle is shown for reference. Requirements and benefits may change in the next announcement.</p></section>
            @else
            @php($labels=['yes'=>'Condition satisfied','no'=>'Condition not satisfied','unknown'=>'Insufficient information','clarify'=>'Requires provider clarification'])
            <section @class(['notice','mismatch'=>$assessment==='no'])>
                <h2>Eligibility assessment</h2>
                <p>{{ $assessment==='yes'?'Potential match':$labels[$assessment] }}. The provider makes the final decision.</p>
                @if($reasons)<ul>@foreach($reasons as [$reason,$state])<li>{{ $reason }} — {{ $labels[$state] }}</li>@endforeach</ul>@endif
                @if(! request()->attributes->has('betaGuest') && $assessment==='unknown' && auth()->user()?->hasVerifiedEmail())<a href="{{ route('study') }}">Review my study profile</a>@endif
            </section>
            <section>
                <h2>Required documents</h2>
                @forelse($requirements as $requirement)<p class="row"><x-icon name="list-checks" size="20"/>{{ $requirement }}</p>
                @empty<p>Check the original announcement for requirements.</p>@endforelse
            </section>
            @endif
            @unless(config('discovery.official') && $item->availability==='closed')
            <section>
                <h2>Application process</h2>
                <p>{{ $item->instructions??'Confirm instructions with the provider.' }}</p>
            </section>
            @endunless
            <footer class="muted">Latest revision {{ $item->revision_number }} · Published {{ Illuminate\Support\Carbon::parse($item->published_at)->tz('Asia/Manila')->format('M j, Y H:i').' PHT' }}</footer>
        </article>
        <aside class="panel source-panel" aria-labelledby="source-heading">
            <h2 id="source-heading">Source &amp; application</h2>
            <div class="source-check">
                @if(str_starts_with($item->title,'DEMO ·'))
                    <span class="badge"><x-icon name="book-open" size="16"/>Demo listing · practice only</span>
                @else
                    <x-badge status="verified"/>
                @endif
                <h3>{{ $item->provider }}</h3>
                @if($item->method==='owner')
                    <p class="muted">Announcement published on {{ parse_url($item->evidence_url, PHP_URL_HOST) }}</p>
                @endif
                @if(! request()->attributes->has('betaGuest') && auth()->user()?->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
                <form data-inline method="post" action="{{ route('provider.follow',$item->slug) }}">@csrf<x-button secondary type="submit" name="action" :value="$following?'unfollow':'follow'">{{ $following?'Unfollow provider':'Follow provider' }}</x-button></form>
                @endif
                <p>{{ match ($item->method) {'human'=>'Reviewed by a person', 'owner'=>'Official announcement checked', default=>'Automatically verified'} }} · {{ Illuminate\Support\Carbon::parse($item->checked_at)->tz('Asia/Manila')->format('M j, Y') }}</p>
            </div>
            @if($item->method==='owner' && !isset($links['source']))
                <p class="muted">The link is unavailable until the next successful check.</p>
            @endif
            @if(!isset($links['source']) && !isset($links['application']) && $item->availability==='open')
                <div class="link-note"><h3>Links unavailable</h3><p>{{ str_starts_with($item->title,'DEMO ·')?'This sample has no live application.':'No current source or application link passed the safety checks. Check back later.' }}</p></div>
            @else
                @foreach(['application'=>'Apply with provider','source'=>'View official source','contact'=>'Email provider'] as $purpose=>$label)
                @continue(config('discovery.official') && $item->availability==='closed' && $purpose!=='source')
                @if(isset($links[$purpose]))
                @php($link=$links[$purpose])
                @if($purpose!=='contact')<small>Last successful check · {{ Illuminate\Support\Carbon::parse($link['checked'])->tz('Asia/Manila')->format('M j, Y H:i').' PHT' }}</small>@endif
                <x-button :data-dialog="$purpose">@if($purpose==='contact')<x-icon name="envelope-simple" size="20"/>@endif{{ $link['messenger']?'Message provider on Messenger':$label }}</x-button>
                <x-dialog :id="$purpose" title="Leaving IskoLink">
                @if($purpose==='contact' || $link['messenger'])
                    <p>This opens {{ $purpose==='contact'?'your email app':'Messenger' }}. Nothing is sent automatically. Never share passwords or one-time codes.</p>
                @else
                    <p>{{ $item->availability==='closed'?'This announcement is for a past cycle. Applications are closed.':'Applications take place on the provider’s website. The destination may change after verification.' }}</p>
                @endif
                <p class="row"><x-icon name="arrow-square-out"/>{{ $link['host'] }}</p>
                <form method="post" action="{{ route('leave',[$item->slug,$purpose,$link['id']]) }}">@csrf
                <input type="hidden" name="version" value="{{ $link['version'] }}">
                <input type="hidden" name="host" value="{{ $link['host'] }}">
                <x-dialog-actions><x-button type="submit" name="confirm" value="1">Continue to {{ $link['host'] }}</x-button></x-dialog-actions>
                </form></x-dialog>
                @elseif($purpose!=='contact' && $item->method!=='owner')
                <p>{{ ucfirst($purpose) }} link unavailable. {{ $purpose==='application' && $item->availability!=='open'?'Applications are not confirmed open.':'A current link check is required.' }}</p>
                @endif
                @endforeach
            @endif
            <div class="link-note safety">
                <h3><x-icon name="flag" size="20"/>Before you apply</h3>
                <p>Check the destination and provider name. Stop if asked for a processing fee, password or one-time code.</p>
                @if(isset($links['source']) && !isset($links['contact']) && !$links['source']['messenger'])
                    <p>For questions, use the contact details in the official announcement.</p>
                @endif
            </div>
            @php($contact=config('discovery.safety_contact'))
            @if(is_string($contact) && filter_var($contact,FILTER_VALIDATE_EMAIL) && !preg_match('/[?#%]/',$contact))
                <a href="mailto:{{ $contact }}?subject={{ rawurlencode('IskoLink listing '.$item->id) }}">Report a suspicious, misleading, fraudulent or expired listing</a>
            @endif
        </aside>
    </div>
</div>
</x-site>
