<x-site active="Explore">
<div class="wrap stack" role="main">
<a class="row" href="{{ route('search',$filters) }}"><x-icon name="arrow-left" size="20"/>Back to scholarships</a>
<div class="catalog-grid home-grid">
<article class="panel stack">
<small>{{ strtoupper($item->provider_type) }} · {{ $item->cycle }}</small>
<h1>{{ $item->title }}</h1><p class="muted">{{ $item->provider }}</p>
<div class="row"><x-icon name="calendar-blank"/>{{ ucfirst($item->availability) }} · Deadline {{ $item->deadline_at ? Illuminate\Support\Carbon::parse($item->deadline_at)->tz('Asia/Manila')->format('M j, Y H:i T') : ($item->deadline??'not confirmed') }}</div>
@include('library-actions')
@php($contact=config('discovery.safety_contact'))
@if(is_string($contact) && filter_var($contact,FILTER_VALIDATE_EMAIL) && !preg_match('/[?#%]/',$contact))
<a href="mailto:{{ $contact }}?subject={{ rawurlencode('IskoLink listing '.$item->id) }}">Report a suspicious, misleading, fraudulent or expired listing</a>
@endif
<hr>
@foreach(['description'=>'Overview','benefits'=>'Benefits','eligibility'=>'Eligibility'] as $field=>$label)
<h3>{{ $label }}</h3><p>{{ $item->$field??'Not specified by the provider.' }}</p>
@endforeach
@php($labels=['yes'=>'Condition satisfied','no'=>'Condition not satisfied','unknown'=>'Insufficient information','clarify'=>'Requires provider clarification'])
<div class="notice"><h3>Eligibility assessment</h3>
<p>{{ $assessment==='yes'?'Potential match':$labels[$assessment] }}. The provider makes the final decision.</p>
@foreach($reasons as [$reason,$state])<p>{{ $reason }} — {{ $labels[$state] }}</p>@endforeach</div>
<h3>Required documents</h3>
@forelse($requirements as $requirement)<p class="row"><x-icon name="list-checks"/>{{ $requirement }}</p>
@empty<p>Check the original announcement for requirements.</p>@endforelse
<h3>Application process</h3><p>{{ $item->instructions??'Confirm instructions with the provider.' }}</p>
<h3>Latest revision</h3><p>{{ $item->revision_number }} · Published {{ $item->published_at }}</p>
</article>
<aside class="panel stack">
<h2>Source &amp; application</h2>
<div class="notice"><x-badge status="verified"/><p>{{ $item->method==='human'?'Reviewed by a person':'Automatically verified' }} · {{ Illuminate\Support\Carbon::parse($item->checked_at)->tz('Asia/Manila')->format('M j, Y') }}</p></div>
<h3>{{ $item->provider }}</h3>
@foreach(['source'=>'View official source','application'=>'Apply with provider'] as $purpose=>$label)
@if(isset($links[$purpose]))
@php($link=$links[$purpose])
<small>Last successful check · {{ Illuminate\Support\Carbon::parse($link['checked'])->tz('Asia/Manila')->format('M j, Y H:i T') }}</small>
<x-button :data-dialog="$purpose">{{ $label }}</x-button>
<x-dialog :id="$purpose" title="Leaving IskoLink">
<p>Applications take place on the provider’s website. The destination may change after verification.</p>
<p class="row"><x-icon name="arrow-square-out"/>{{ $link['host'] }}</p>
<form method="post" action="{{ route('leave',[$item->slug,$purpose,$link['id']]) }}">@csrf
<input type="hidden" name="version" value="{{ $link['version'] }}">
<input type="hidden" name="host" value="{{ $link['host'] }}">
<x-button type="submit" name="confirm" value="1">Continue to {{ $link['host'] }}</x-button>
</form></x-dialog>
@else
<p>{{ ucfirst($purpose) }} link unavailable. {{ $purpose==='application' && $item->availability!=='open'?'Applications are not confirmed open.':'A current link check is required.' }}</p>
@endif
@endforeach
</aside>
</div></div></x-site>
