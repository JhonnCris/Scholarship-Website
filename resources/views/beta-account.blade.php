@php($signup = $page === 'register')
<div class="account-intro">
    <h1>{{ $signup ? 'Create a test account' : 'Sign in' }}</h1>
    <p class="muted">{{ $signup ? 'Use the code you received. No name or email needed.' : 'Use your tester number and the password you chose.' }}</p>
</div>
@if($errors->any())
    <div role="alert" class="error">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
@endif
<form class="stack" action="{{ route($page) }}" method="post">
    @csrf
    @if($signup)
        <label>Invitation code
            <input name="invitation" autocomplete="one-time-code" spellcheck="false" autocapitalize="characters" maxlength="32" required aria-describedby="code-help">
        </label>
        <small id="code-help">Paste the whole code. The first two digits are your tester number. Keep that number for sign-in.</small>
    @else
        <x-field label="Tester number" name="tester" inputmode="numeric" autocomplete="username" maxlength="2" placeholder="For example, 01" required/>
    @endif
    <label>{{ $signup ? 'Choose a password' : 'Password' }}
        <input name="password" autocomplete="{{ $signup ? 'new-password' : 'current-password' }}" type="password" required maxlength="128" @if($signup) minlength="15" aria-describedby="length-help" @endif>
    </label>
    @if($signup)
        <small id="length-help">Use at least 15 characters. Try several unrelated words. Use this password only for this test.</small>
        <x-field label="Type your password again" name="password_confirmation" type="password" autocomplete="new-password" minlength="15" maxlength="128" required/>
    @endif
    <label class="row" hidden data-show-test><input type="checkbox"> Show {{ $signup ? 'passwords' : 'password' }}</label>
    @if($signup)
        <label class="row"><input type="checkbox" name="adult" value="1" required> I am at least 18 years old.</label>
        <div class="consent">
            <input type="checkbox" id="terms" name="terms" value="1" required aria-labelledby="terms-label">
            <span id="terms-label"><label for="terms">I agree to the</label> <a href="/terms" target="_blank" rel="noopener">Terms and Conditions</a> and acknowledge the <a href="/privacy-notice" target="_blank" rel="noopener">Privacy Notice</a>.</span>
        </div>
    @endif
    <x-button type="submit">{{ $signup ? 'Create test account' : 'Sign in' }}</x-button>
</form>
<div class="auth-switch">
    @if($signup) Already registered? <a href="/login">Sign in</a>
    @else First visit? <a href="/register">Create a test account</a>
    @endif
</div>
<a class="browse-link" href="/search">Browse without an account</a>
