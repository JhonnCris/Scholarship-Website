@php
[$title,$intro,$button] = match($page) {
 'login'=>['Sign in','Access your saved scholarships and personal tracker.','Sign in'],
 'register'=>['Create account','Save scholarships and track your applications for free.','Create account'],
 'forgot'=>['Reset password','Enter your account email to receive reset instructions.','Send reset link'],
 'reset'=>['Choose a password','Choose a new password for your account.','Update password'],
 'verify'=>['Verify your email','Verify your email address before continuing.',null],
 'profile'=>['My profile','Manage your IskoLink account and study preferences.',null],
 'study'=>['Your study profile','Optional education details help us find relevant scholarships.',null],
};
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>{{ $title }} · IskoLink</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body @class(['accounts','auth-page'=>!!$button])>
<header>
<a href="/" class="wordmark">IskoLink.</a>
@if($button)
<a class="browse-link" href="/"><x-icon name="arrow-left" size="16"/>Back to home</a>
@else
<a class="back row" href="{{ $page==='forgot'?route('login'):'/' }}"><x-icon name="arrow-left"/>{{ $title }}</a>
<a href="/" class="desktop">Home</a>
<div class="row account">
@include('bell')
<a href="{{ route('profile') }}" aria-label="Profile"><x-icon name="user-circle"/></a>
@guest<a class="btn secondary desktop" href="{{ route('login') }}">Sign in</a>@endguest
</div>
@endif
</header>
<main>
<div class="account-intro">
    <h1>{{ $title }}</h1>
    <p class="muted">{{ $intro }}</p>
</div>
@if(session('status'))<x-state>{{ session('status') }}</x-state>@endif
@if($button)
@if($page==='register' && in_array(config('mail.default'),['array','log']))
<p class="qa-hint">Use fictional details only. Test emails won’t be delivered.</p>
@endif
<form class="stack" method="post" action="{{ $page==='reset'?route('password.update'):url()->current() }}">
@csrf
@if($page==='register')<x-field label="Full name" name="name" :value="old('name')" autocomplete="name" required placeholder="Student name"/>@endif
@if($page==='reset')<input type="hidden" name="token" value="{{ $token }}">@endif
<x-field label="Email address" name="email" type="email" autocomplete="email" placeholder="student@example.com" :value="old('email',request()->string('email')->toString())" required/>
@if($page!=='forgot')
<div class="password-block">
    <div class="row spread">
        <label for="password">Password</label>
        @if($page==='login')<a href="{{ route('password.request') }}">Forgot password?</a>@endif
    </div>
    <input id="password" name="password" type="password" autocomplete="{{ $page==='login'?'current-password':'new-password' }}" placeholder="Enter your password" required @if($page!=='login') aria-describedby="password-hint" minlength="15" @endif>
    @error('password')<x-state type="error">{{ $message }}</x-state>@enderror
    @if($page!=='login')<small id="password-hint">Use at least 15 characters.</small>@endif
</div>
@endif
@if(in_array($page,['register','reset']))
<x-field label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required placeholder="Re-enter your password"/>
@endif
@if($page==='register')
<div class="consent">
    <input type="checkbox" id="terms" name="terms" value="1" required aria-labelledby="consent-text" @checked(old('terms'))>
    <span id="consent-text"><label for="terms">I agree to the</label> <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms and Conditions</a> and acknowledge the <a href="{{ route('privacy.notice') }}" target="_blank" rel="noopener">Privacy Notice</a>.</span>
</div>
@error('terms')<x-state type="error">{{ $message }}</x-state>@enderror
@endif
@if($page==='login')<input type="hidden" name="scholarship" value="{{ is_string(request('scholarship')) ? request('scholarship') : '' }}">@endif
<x-button type="submit">{{ $button }}</x-button>
</form>
<div class="auth-switch">
    @if($page==='login')
        New to IskoLink? <a href="{{ route('register') }}">Create account</a>
    @elseif($page==='register')
        Already have an account? <a href="{{ route('login') }}">Sign in</a>
    @else
        <a href="{{ route('login') }}">Back to sign in</a>
    @endif
</div>
@elseif($page==='verify')
@if(in_array(config('mail.default'),['array','log']))
<x-state type="error">Email delivery is unavailable in this test environment.</x-state>
@else
<form action="{{ route('verification.send') }}" method="post">@csrf<x-button type="submit">Resend email</x-button></form>
@endif
@elseif($page==='study')
<form class="stack" method="post">@csrf
<x-field name="education_level_id" label="Education level" :options="$levels" :value="old('education_level_id',$profile?->education_level_id)"/>
<x-field name="academic_program" label="Degree / program" :value="old('academic_program',$profile?->academic_program)" maxlength="150"/>
<x-field name="region_id" label="Region" :options="$regions" :value="old('region_id',$profile?->region_id)"/>
<x-field name="year_level" label="Year level" :options="[1=>'First year','Second year','Third year','Fourth year','Fifth year','Sixth year']" :value="old('year_level',$profile?->year_level)"/>
<label class="row"><input type="checkbox" name="receiving_scholarship" value="1" @checked(old('receiving_scholarship',$profile?->receiving_scholarship))>Already receiving a scholarship</label>
<div class="row"><x-button type="submit">Save and continue</x-button><a class="btn secondary" href="{{ route('profile') }}">Skip for now</a></div>
</form>
@else
<article><h3>{{ auth()->user()->name }}</h3><p>{{ auth()->user()->email }}</p>
<a class="row" href="{{ route('study') }}"><x-icon name="user-circle"/>Study profile</a><a href="/privacy">Privacy and account</a><a href="/saved">Saved scholarships</a><a href="/tracker">Application tracker</a><a href="/search?matches=1" data-recommendations>Recommended scholarships</a><span role="status" data-progress></span></article>
<a class="row" href="/notifications"><x-icon name="bell-simple"/>Notifications</a>
<details @if($errors->has('name')) open @endif><summary>Edit profile</summary>
<form class="stack" method="post">@csrf
<x-field name="name" label="Full name" :value="auth()->user()->name" required/>
<x-button type="submit">Save name</x-button>
</form></details>
<details @if($errors->has('current_password')) open @endif><summary>Manage sessions</summary>
<form class="stack" action="{{ route('sessions.revoke') }}" method="post">@csrf
<x-field type="password" name="current_password" label="Current password" autocomplete="current-password" required/>
<x-button type="submit">Sign out other sessions</x-button>
</form></details>
@endif
@if(in_array($page,['profile','verify']))
<x-button data-dialog="logout" secondary>Sign out</x-button>
<x-dialog id="logout" title="Sign out?"><p>Your account information will remain saved.</p>
<form action="{{ route('logout') }}" method="post">@csrf<x-button type="submit">Sign out</x-button></form></x-dialog>
@endif
@if(session('inbox'))
<x-dialog id="inbox" title="Check your inbox"><p>If an account exists for that email, a reset link will be sent.</p>
<a class="btn secondary" href="{{ route('login') }}">Back to sign in</a></x-dialog>
@endif
</main>
</body></html>


