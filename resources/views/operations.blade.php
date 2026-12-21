<x-admin title="Operations"><main id="content" class="recommendations stack">
<h1>Operations</h1>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($metrics)
<h2>Current activity</h2>
<dl class="admin-metrics">@foreach($metrics as $label=>$value)<div class="row spread"><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
<p>Signals expire after three minutes. Missing signals can indicate a stopped service, a backlog or a cold cache. Counts reflect database records.</p>@endif
@if($controls)
<h2>Emergency controls</h2>
<p>Resuming a control cannot enable disabled configuration.</p>
@foreach($controls as $scope=>$paused)
<details><summary>{{ ucfirst($scope) }} · {{ $paused?'Paused':'No emergency pause' }}</summary>
<form class="stack" method="post">@csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="action" value="{{ $paused?'resume':'pause' }}">
<p>{{ $paused?'Resume':'Pause' }} {{ $scope }}</p>@include('decision-fields')</form></details>
@endforeach
@endif
@if($audit->isNotEmpty())<h2>Recent audit events</h2>
@foreach($audit as $event)<p>{{ $event->occurred_at }} · {{ $event->action }} · {{ $event->entity_type }} #{{ $event->entity_id }}</p>@endforeach
@endif
</main></x-admin>
