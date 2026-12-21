<x-admin title="Staff enrollment" :access="true">
<main id="content" class="stack">

@if(isset($codes))
<h1>Recovery codes</h1><p>Store these one-use codes privately. You will not see them again.</p>
@foreach($codes as $code)<code>{{ $code }}</code>@endforeach
<a class="btn" href="{{ route('staff.login') }}">Sign in</a>
@else
<h1>Set up staff access</h1>
<p>Enter the setup key in your authenticator. Keep it private.</p>
<code>{{ $secret }}</code>
<form class="stack" method="post">@csrf
<x-field name="name" label="Full name" required/>
<x-field name="password" type="password" autocomplete="new-password" label="Password (15 characters minimum)" required/>
<x-field name="password_confirmation" type="password" autocomplete="new-password" label="Confirm password" required/>
<x-field name="factor" label="Authenticator code" autocomplete="one-time-code" required/>
<x-button type="submit">Activate account</x-button>
</form>
@endif
</main></x-admin>
