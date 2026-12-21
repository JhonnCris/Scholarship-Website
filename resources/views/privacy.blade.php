<x-site active="Profile"><main class="wrap recommendations stack">
<a href="/profile">Back to profile</a><h1>Privacy and account</h1>
<p>Your study profile and saved scholarships are private. Do not store financial information or application documents here.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<h2>Personalized matching</h2>
<p>{{ $matching ? 'On. Your study details are used to compare published requirements.' : 'Off. You can still browse every public listing.' }}</p>
<a href="/study">Review study information</a>
@if($hasStudy)
<form method="post" action="{{ route('study.withdraw') }}" class="stack">@csrf
<p>Withdrawal removes your study profile now. Your saved scholarships and account stay available.</p>
<x-button type="submit" secondary>Withdraw and remove study details</x-button>
</form>
@endif
<p>Correct your name in <a href="/profile">My profile</a>. For other corrections, access or objections, @include('privacy-contact'). Do not send passwords or private documents.</p>
<a href="/privacy-notice">Read the privacy notice</a>
<h2>Account deletion</h2>
@if($pending)<p role="status">{{ $reviewed?'Staff reviewed your request.':'Deletion request pending.' }} You can cancel while your account is active.</p>@endif
<p>Request deletion, then confirm permanently with your password. We aim to complete approved requests within 30 days, subject to lawful exceptions. Staff may review the request but cannot confirm on your behalf. A documented retention hold pauses erasure for exceptional review. We remove identifying account details. Restricted audit records retain internal IDs. Earlier backups may still identify you until they expire.</p>
@if(!\App\Identity\StudentErasure::enabled())<p class="notice">Permanent erasure is disabled. You can still request or cancel deletion. Your account remains active.</p>
@elseif(\App\Identity\StudentErasure::held(auth()->id()))<p role="status">A retention hold requires exceptional review. Erasure is paused.</p>
@elseif($pending && (! app()->environment('production') || $reviewed))
<x-button secondary data-dialog="erase">Permanently erase account</x-button>
<x-dialog id="erase" title="Permanently erase your account?">
<form class="stack" method="post">@csrf
<input type="hidden" name="request_id" value="{{ $pending }}">
<input type="hidden" name="confirm" value="1">
<p>This removes your profile, saved scholarships and private data, and signs you out everywhere. You cannot undo it.</p>
<label>Password to erase<input type="password" name="current_password" required autocomplete="current-password"></label>
<label><input type="checkbox" name="final_consent" value="1" required> I consent to permanent deletion.</label>
<x-dialog-actions><x-button type="submit" name="action" value="erase">Erase my account permanently</x-button></x-dialog-actions>
</form></x-dialog>
@endif
@if($pending)<p role="status">A deletion request is pending.</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<x-button secondary data-dialog="privacy">{{ $pending?'Cancel request':'Request account deletion' }}</x-button>
<x-dialog id="privacy" :title="$pending?'Cancel request?':'Request account deletion?'">
<form class="stack" method="post">@csrf
<x-field type="password" name="current_password" label="Current password" autocomplete="current-password" required/>
<label class="row"><input type="checkbox" name="confirm" value="1" required>I confirm this request.</label>
<x-dialog-actions><x-button type="submit" name="action" :value="$pending?'cancel':'request'">Confirm</x-button></x-dialog-actions></form></x-dialog>
@if(session('privacy_status'))<dialog id="inbox" aria-labelledby="result"><div class="dialog-heading success"><x-icon name="check"/><h2 id="result">{{ $pending?'Account deletion requested':'Request cancelled' }}</h2></div><form method="dialog" class="dialog-actions"><x-button type="submit" autofocus>Done</x-button></form></dialog>@endif
<h2>Download my data</h2>
<p>Your JSON file includes your account, study profile, preferences, follows, saved searches, bookmarks and application plans. Keep it private.</p>
<form class="panel stack" method="post" action="/privacy/export">@csrf
<label>Confirm password to download<input type="password" name="current_password" required autocomplete="current-password"></label>
<x-button type="submit">Download my data</x-button>
</form></main></x-site>
