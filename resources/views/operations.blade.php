<x-admin title="Operations"><main id="content" class="recommendations stack desk">
<h1>Operations</h1>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($metrics)
@php
    $groups = [
        'Background services'=>['list-checks',['Scheduler signal','Database queue signal','Queue backlog','Failed jobs']],
        'Email delivery'=>['envelope-simple',['Pending dispatches','Overdue mail attempts','Failed mail deliveries']],
    ];
    $catalog = array_diff_key($metrics,array_flip(array_merge($groups['Background services'][1],$groups['Email delivery'][1])));
@endphp
<section class="sheet">
    <div class="sheet-head"><h2><x-icon name="graduation-cap"/>Scholarship catalog</h2></div>
    <dl class="catalog-data">
        @foreach($catalog as $label=>$value)
        <div><dt>{{ $label }}</dt><dd @class(['attention'=>is_numeric($value) && $value>0 && in_array($label,['Open blocking findings','Failed scans','Paused after repeated failures'])])>{{ $value }}</dd></div>
        @endforeach
    </dl>
</section>
<div class="service-grid">
@foreach($groups as $title=>[$icon,$labels])
<section class="sheet">
    <div class="sheet-head"><h2><x-icon :name="$icon"/>{{ $title }}</h2></div>
    <dl class="service-data">
    @foreach($labels as $label)
        @php($value=$metrics[$label])
        <div><dt>{{ $label }}</dt><dd class="tag" data-tone="{{ is_numeric($value)?($value>0?'warning':'neutral'):$value }}">{{ $value }}</dd></div>
    @endforeach
    </dl>
    @if($loop->first)
    <p class="service-note">Signals expire after three minutes. A missing signal can mean a cold cache, a backlog or a stopped service.</p>
    @else
    <p class="service-note">Unfinished mail attempts appear as overdue ten minutes after their scheduled retry.</p>
    @endif
</section>
@endforeach
</div>
@endif
@if($controls)
<section class="sheet folds">
<div class="sheet-head"><div><h2>Emergency controls</h2>
<p>Resuming a service only removes its emergency pause. Disabled settings stay off.</p></div></div>
@foreach($controls as $scope=>$paused)
<details><summary>{{ ucfirst($scope) }} <span class="tag" data-tone="{{ $paused?'warning':'neutral' }}">{{ $paused?'Paused':'No emergency pause' }}</span></summary>
<form class="stack" method="post">@csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="action" value="{{ $paused?'resume':'pause' }}">
<p>{{ $paused?'Resume':'Pause' }} {{ $scope }}</p>@include('decision-fields')</form></details>
@endforeach
</section>
@endif
@if($audit->isNotEmpty())
<section class="sheet">
<div class="sheet-head"><h2><x-icon name="clipboard-text"/>Recent audit events</h2><span class="tag">Manila time</span></div>
<table class="event-log">
    <thead><tr><th>When</th><th>Action</th><th>Record</th></tr></thead>
    <tbody>
    @foreach($audit as $event)
        @php($at=\Illuminate\Support\Carbon::parse($event->occurred_at,'UTC')->tz('Asia/Manila'))
        <tr>
            <td><time datetime="{{ $at->format('Y-m-d\TH:i:s.uP') }}" title="{{ $event->occurred_at }}">{{ $at->format('M j, Y') }} <small>{{ $at->format('g:i:s A') }}</small></time></td>
            <td title="{{ $event->action }}">{{ ucfirst(str_replace(['_','-','.'],' ', $event->action)) }}</td>
            <td>{{ ucfirst(str_replace('_',' ', $event->entity_type ?? 'Record')) }} <strong>#{{ $event->entity_id }}</strong></td>
        </tr>
    @endforeach
    </tbody>
</table>
</section>
@endif
</main></x-admin>
