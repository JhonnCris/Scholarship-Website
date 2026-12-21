<x-site active="Administration"><main class="wrap recommendations stack">
<h1>Trusted sources</h1><a href="/admin/collection">Collection activity</a>
@if(config('discovery.directory_only'))
<p>Explore links to official provider websites. These links do not grant collection rights. Collection and replay are disabled.</p>
@elseif(config('discovery.official'))
@include('official-sources')
@else
<p>Only authorized URLs may be collected. Publication requires staff review.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($providers->isNotEmpty())
<form method="post" class="panel stack">@csrf
<label>Verified provider<select name="provider">@foreach($providers as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
<label>Official source URL<input name="url" type="url" required></label>
<label class="row"><input type="checkbox" name="confirm" value="1" required>I confirmed the provider identity.</label>
<x-button type="submit" name="action" value="register">Register for review</x-button></form>
@else<p>No approved providers are available.</p>@endif
@foreach($items as $row)
<article class="panel stack"><h2>{{ $row->name }}</h2><p>{{ $row->official_url }}</p>
<p>Provider {{ $row->provider_status }} · Source {{ $row->approval }}</p>
@if($row->approved_at && $row->approval==='approved' && in_array($row->method,['structured','html','rss','transcription']))
@if($row->method==='transcription')
<form class="stack" method="post" action="{{ route('replay',$row->id) }}">@csrf
<input type="hidden" name="proposal" value="{{ $row->proposal }}">
<label>PDF page reference<input required maxlength="60" name="page"></label>
<label>Original passage<textarea name="evidence" required maxlength="5000"></textarea></label>
<label>Transcribed fields<textarea name="transcription" rows="10" required maxlength="12000" placeholder="Title: …&#10;Program ID: …&#10;Cycle: …&#10;Description: …&#10;Eligibility: …&#10;Benefits: …&#10;Open: yes/no&#10;Deadline: YYYY-MM-DD&#10;Requirement: …&#10;Application URL: https://…"></textarea></label>
<p>Use one field per line. Repeat Requirement for each item. Leave out missing facts.</p>
<label><input type="checkbox" name="confirm" value="1" required>I checked the cited original and have permission to transcribe it.</label>
<x-button type="submit">Submit for independent review</x-button></form>
@else
<form method="post" action="{{ route('replay',$row->id) }}">@csrf<x-button type="submit" name="confirm" value="1">Reprocess stored evidence</x-button></form>
@if($row->access_mode==='fetch' && config('discovery.collection_enabled'))
<form method="post" action="{{ route('replay',$row->id) }}">@csrf<input type="hidden" name="fetch" value="1"><x-button type="submit" name="confirm" value="1">Collect approved source</x-button></form>
@endif
@endif
@endif
@if($row->proposal)<p>{{ $row->permission_evidence }}</p><p>{{ $row->method }} · {{ $row->access_mode }} · {{ $row->access_mode==='fetch'?'Every '.$row->interval_minutes.' minutes':'Manual review' }} · Expires {{ $row->expires_at }}</p>
@if(!$row->approved_at && !$row->automatic && in_array($row->method,['structured','html','rss','transcription']) && $row->requested_by!==auth()->id())
<form method="post" class="stack">@csrf<input type="hidden" name="id" value="{{ $row->id }}"><input type="hidden" name="proposal" value="{{ $row->proposal }}">
<label class="row"><input type="checkbox" name="confirm" value="1" required>I independently verified identity, evidence, access terms and scope.</label>
<x-button type="submit" name="action" value="approve">Approve source</x-button></form>@endif
@endif
<form method="post" class="stack">@csrf<input type="hidden" name="id" value="{{ $row->id }}">
<label>Permission evidence or suspension reason<textarea name="evidence" required minlength="12"></textarea></label>
<label>Collection method<select name="method"><option value="structured">Structured feed</option><option value="html">HTML</option><option value="rss">RSS</option><option value="transcription">PDF citation (stored evidence only)</option></select></label>
<label>Permitted access<select name="access_mode"><option value="replay">Stored evidence only</option><option value="fetch">Exact URL retrieval</option></select></label>
<label>Interval in minutes<input type="number" min="60" max="43200" name="interval" value="1440"></label>
<label>Decision<select name="action"><option value="request">Request approval</option><option value="suspend">Suspend source</option><option value="provider">Suspend entire provider</option></select></label>
<label class="row"><input type="checkbox" name="confirm" value="1" required>I confirm this decision and its scope.</label>
<x-button type="submit">Record decision</x-button></form></article>
@endforeach
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
@endif
</main></x-site>
