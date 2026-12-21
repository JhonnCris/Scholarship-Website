<x-admin title="Review scholarship"><main id="content" class="recommendations stack">
<a href="/admin/reviews">Verification queue</a>
<h1>{{ $item->title }}</h1>
<p>{{ $item->name }} · {{ $cycle->cycle }} · Revision {{ $item->revision_number }}</p>
@if(session('decision'))<dialog id="inbox" aria-labelledby="result"><div class="dialog-heading success"><x-icon name="check"/><h2 id="result">Decision recorded</h2></div><p>{{ ucfirst(session('decision')) }}</p><form method="dialog" class="dialog-actions"><x-button type="submit" autofocus>Done</x-button></form></dialog>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<article class="panel stack"><h2>Source evidence</h2>
<p>{{ $item->original_url }} · {{ $item->observed_at }}</p>
<x-admin-evidence :passage="$item->passage"/>
<p>Provider {{ $item->provider_status }} · Source {{ $item->source_status }}</p>
@foreach(['description','eligibility','benefits','instructions'] as $field)<h3>{{ ucfirst($field) }}</h3><p>{{ $item->$field??'Unknown' }}</p>@endforeach
@if(config('discovery.official'))
<p>Opens {{ $item->opens_on??'Not specified' }} · {{ ucfirst($availability) }}</p>
@foreach($facts['eligibility_rules'] as $rule)<p>{{ $rule->original }}</p>@endforeach
@endif
<p>Deadline {{ $item->deadline_at??$item->deadline_date??'Unknown' }}</p>
@foreach($facts['revision_requirements'] as $req)<p>{{ $req->requirement }}</p>@endforeach
@foreach($links as $link)
<p>{{ ucfirst($link->purpose) }} · {{ $link->health }} · {{ $link->original_url }}</p>
@if($link->final_url && $link->final_url!==$link->original_url)<p>Observed destination · {{ $link->final_url }}</p>@endif
@if(auth()->user()->hasPermission('approve-trust-change') && !in_array($link->health,['blocked','suspicious']))
<form method="post" action="{{ route('review.destination',$item->id) }}" class="stack">@csrf
<input type="hidden" name="link" value="{{ $link->id }}"><input type="hidden" name="stamp" value="{{ $stamp }}">
<label class="row"><input type="checkbox" name="confirm" value="1" required>I verified this exact destination and its official authorization. @if(config('discovery.official'))Approval requests a single HTTPS header check for this source.@endif</label>
<x-button type="submit" secondary>Approve {{ $link->purpose }} destination</x-button>
</form>@endif
@endforeach
<details><summary>Decision history</summary>@foreach($decisions as $entry)<p>Revision {{ $entry->revision_number }} · {{ $entry->occurred_at }} · {{ $entry->action }} · {{ $entry->notes }}</p>@endforeach</details>
@foreach($risks as $risk)<p>{{ $risk->severity }} · {{ $risk->reason }} · {{ $risk->resolved_at?'Resolved':'Open' }}</p>@endforeach
</article>
@php
$current=$state && $state->revision_number===$item->revision_number;
$choices=$current && $state->status==='published'?['suspend','quarantine','unpublish','remove','correct']:($current && in_array($state->status,['unpublished','archived'])?['request','restore']:['review','publish','recheck','reject','correct','merge']);
@endphp
@if($terminal)
<p>This revision was rejected or merged. Its history remains available.</p>
@else
<form method="post" class="panel stack">@csrf
<input type="hidden" name="stamp" value="{{ $stamp }}"><input type="hidden" name="previous" value="{{ $last->id??0 }}">
<h2>Review decision</h2>
@if($last)<p>Latest decision · {{ $last->action }} · {{ $last->occurred_at }}</p><p>{{ $last->notes }}</p>@endif
@if(!in_array('remove',$choices))
<fieldset><legend>Evidence checked for approval</legend>
@foreach($checks as $check)<label class="row"><input type="checkbox" name="checks[{{ $check }}]" value="1">{{ ucfirst($check) }}</label>@endforeach</fieldset>
@endif
@if($peers->isNotEmpty() && in_array('merge',$choices))
<h3>Possible duplicates</h3>
<label>Merge into<select name="target"><option value="">Select a candidate</option>@foreach($peers as $peer)<option value="{{ $peer->id }}">#{{ $peer->id }} {{ $peer->title }}</option>@endforeach</select></label>
@foreach($peers as $peer)<a href="{{ route('review',$peer->id) }}">Compare evidence #{{ $peer->id }}</a>@endforeach
<label class="row"><input type="checkbox" name="distinct" value="1">I verified that these are separate programs.</label>
@endif
@if(in_array('correct',$choices))
<details><summary>Correct extraction from source</summary>
<label>Field<select name="field">@foreach(['title','summary','description','benefits','instructions','eligibility','deadline_date','opens_on'] as $field)<option value="{{ $field }}">{{ ucfirst(str_replace('_',' ',$field)) }}</option>@endforeach</select></label>
<label>Correction supported by evidence (YYYY-MM-DD for dates)<textarea name="correction" maxlength="3000"></textarea></label>
<p>Choose Correct below to create a revision for re-verification.</p></details>
@endif
<label>Action<select name="action" required><option value="">Select action</option>
@foreach(array_intersect($peers->isEmpty()?array_diff($choices,['merge']):$choices,$actions) as $a)<option value="{{ $a }}">{{ ['request'=>'Request restoration','restore'=>'Approve restoration','remove'=>'Archive scholarship','publish'=>'Verify and publish'][$a]??ucfirst($a) }}</option>@endforeach
</select></label>
@if(in_array('remove',$choices))<label>Reason<select name="reason"><option value="">Select reason</option>@foreach($reasons as $k=>$name)<option value="{{ $k }}">{{ $name }}</option>@endforeach</select></label>@endif
<label>Investigation notes<textarea name="notes" required maxlength="3000"></textarea></label>
<x-button data-dialog="confirm-review">Review decision</x-button>
<x-dialog id="confirm-review" title="Confirm decision">
<p>The decision will be recorded. Removal hides the listing and blocks republication.</p>
<x-dialog-actions><x-button type="submit" name="confirm" value="1">Confirm decision</x-button></x-dialog-actions></x-dialog>
</form>@endif</main></x-admin>
