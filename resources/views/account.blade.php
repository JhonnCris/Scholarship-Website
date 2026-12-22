@php
$mailReady = \App\Identity\MailjetTransport::available();
[$title,$intro,$button] = match($page) {
 'login'=>['Sign in','Revisit your saved scholarship pages.','Sign in'],
 'register'=>['Create account','Save scholarships and find opportunities that fit your studies.','Create account'],
 'forgot'=>['Reset password','Enter your account email to receive reset instructions.','Send reset link'],
 'reset'=>['Choose a password','Choose a new password for your account.','Update password'],
 'verify'=>['Verify your email','Open the verification link in the same browser to continue.',null],
};
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#142B4A">
<link rel="icon" href="/iskolink.svg" type="image/svg+xml">
<title>{{ $title }} · IskoLink</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body @class(['accounts','auth-page'=>!!$button || $page==='verify'])>
<header>
<a href="/" class="wordmark"><img src="/iskolink.svg" alt="" width="36" height="36">IskoLink.</a>
<a class="browse-link" href="/"><x-icon name="arrow-left" size="16"/>Back to home</a>
</header>
<main>
@if(request()->attributes->has('betaGuest') && in_array($page, ['login','register']))
    @include('beta-account')
@else
@include('beta-notice')
@if(in_array($page,['register','verify']))
<ol class="signup-progress" aria-label="Account setup">
    @foreach(['Details','Security','Verify'] as $step)
        <li @if($page==='verify'?$loop->last:$loop->first) aria-current="step" @endif>{{ $step }}</li>
    @endforeach
</ol>
@endif
<div class="account-intro">
    <h1>{{ $title }}</h1>
    @if($page!=='verify' || $mailReady)<p class="muted">{{ $intro }}</p>@endif
</div>
@if(session('status'))<x-state>{{ session('status') }}</x-state>@endif
@if($button)
@if(in_array($page,['register','forgot']) && !$mailReady)
<p class="qa-hint">Email is paused. {{ $page==='register'?'Registration is temporarily unavailable.':'Please try again later.' }}</p>
@elseif($page==='register' && app()->environment('staging'))
<p class="qa-hint">Use a test inbox you control and fictional student details.</p>
@endif
<form class="stack" method="post" action="{{ $page==='reset'?route('password.update'):url()->current() }}">
@csrf
@if($page==='register')
<fieldset class="signup-step" data-details>
    <legend>Personal details</legend>
<p class="muted">Under 18? <a href="/search">Browse scholarships without an account</a>. Please leave these fields blank.</p>
<label class="row"><input type="checkbox" name="adult" value="1" required>I confirm I am at least 18 years old.</label>
@error('adult')<x-state type="error">Accounts are for people aged 18 or older.</x-state>@enderror
    <div class="name-fields">
        <x-field label="First name" name="first_name" :value="old('first_name')" autocomplete="given-name" maxlength="100" required/>
@unless(app()->environment('production'))
        <x-field label="Middle name (optional)" name="middle_name" :value="old('middle_name')" autocomplete="additional-name" maxlength="100"/>
@endunless
        <x-field label="Last name" name="last_name" :value="old('last_name')" autocomplete="family-name" maxlength="100" required/>
@unless(app()->environment('production'))
        <x-field label="Suffix (optional)" name="suffix" :value="old('suffix')" autocomplete="honorific-suffix" placeholder="Jr., III" maxlength="15"/>
@endunless
    </div>
@endif
@if($page==='reset')<input type="hidden" name="token" value="{{ $token }}">@endif
@if(request()->attributes->has('betaGuest'))
<x-field label="Assigned test account" name="email" type="email" autocomplete="off" :value="request()->attributes->get('betaGuest')" readonly/>
@else
<x-field label="Email address" name="email" type="email" autocomplete="email" placeholder="student@example.com" :value="old('email',request()->string('email')->toString())" required/>
@endif
@if($page==='register')
    <x-button data-next hidden>Continue <x-icon name="arrow-right" size="16"/></x-button>
</fieldset>
<fieldset class="signup-step" data-security>
    <legend>Account security</legend>
    <div class="signup-identity"><span data-address></span><button type="button" data-back hidden>Edit details</button></div>
@endif
@if($page!=='forgot')
<div class="password-block">
    <div class="row spread">
        <label for="password">Password</label>
        @if($page==='login' && !request()->attributes->has('betaGuest'))<a href="{{ route('password.request') }}">Forgot password?</a>@endif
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
    <span id="consent-text"><label for="terms">I agree to the</label> <a href="{{ route('terms') }}" data-dialog="terms-doc" target="_blank" rel="noopener">Terms and Conditions</a> and acknowledge the <a href="{{ route('privacy.notice') }}" data-dialog="privacy-doc" target="_blank" rel="noopener">Privacy Notice</a>.</span>
</div>
@error('terms')<x-state type="error">{{ $message }}</x-state>@enderror
@endif
@if($page==='login')<input type="hidden" name="scholarship" value="{{ is_string(request('scholarship')) ? request('scholarship') : '' }}">@endif
<x-button type="submit" :disabled="in_array($page,['register','forgot']) && !$mailReady">{{ $button }}</x-button>
@if($page==='register')</fieldset>@endif
</form>
<div class="auth-switch">
    @if($page==='login')
        @if(app()->environment('staging'))Invitation only. Use your assigned test password.@else New to IskoLink? <a href="{{ route('register') }}">Create account</a>@endif
    @elseif($page==='register')
        Already have an account? <a href="{{ route('login') }}">Sign in</a>
    @else
        <a href="{{ route('login') }}">Back to sign in</a>
    @endif
</div>
@elseif($page==='verify')
<div class="verify-address"><x-icon name="envelope-simple"/><strong>{{ auth()->user()->email }}</strong></div>
@if(!$mailReady)
<p class="qa-hint">Email is paused. Your account is saved. Sign in again when delivery resumes to request a new link.</p>
@else
<p class="muted">Check Spam or Junk for “Verify your IskoLink email”. If the link expires, request a new one below.</p>
<form data-resend class="stack" action="{{ route('verification.send') }}" method="post">@csrf<x-button type="submit">Resend email</x-button></form>
@endif
<x-button data-dialog="logout" secondary>Sign out</x-button>
@include('logout')
@endif
@if(in_array($page,['login','forgot','verify'])) @include('support-contact') @endif
@if(session('inbox'))
<x-dialog id="inbox" title="Check your inbox"><p>If an account exists for that email, a reset link will be sent.</p>
<x-dialog-actions><a class="btn" href="{{ route('login') }}">Back to sign in</a></x-dialog-actions></x-dialog>
@endif
@if($page==='register')
@foreach(['terms-doc'=>'Terms and Conditions','privacy-doc'=>'Privacy Notice'] as $id=>$name)
<x-dialog :id="$id" :title="$name">
    <div class="legal-body" tabindex="0" role="region" aria-label="{{ $name }}">
    @include('legal-text',['terms'=>$id==='terms-doc','embedded'=>true])
    </div>
    <div class="dialog-actions"><x-button data-dismiss>Back to registration</x-button></div>
</x-dialog>
@endforeach
@endif
@endif
</main>
</body></html>


