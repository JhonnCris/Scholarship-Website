<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>IskoLink · Administration</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="accounts administration">
<header><span class="wordmark">IskoLink.</span><span class="muted">Administration</span></header>
<main>
@guest
<h1>Reviewer sign-in</h1>
<p class="muted">Sign in to return to the administration workspace.</p>
<form action="{{ route('staff.login') }}" method="post" class="stack">
@csrf
<x-field type="email" label="Email address" name="email" placeholder="reviewer@example.com" autocomplete="username" required/>
<x-field type="password" label="Password" name="password" placeholder="Enter password" autocomplete="current-password" required/>
<x-field type="password" label="Authenticator or recovery code" name="factor" autocomplete="one-time-code" required/>
<x-button type="submit">Sign in</x-button>
</form>
@else
<h1>Account activity</h1>
@if(auth()->user()->hasPermission('manage-sources') && ($pendingFeeds = \App\Discovery\FeedInbox::pending()->count()))
<p role="status"><a href="/admin/sources">{{ $pendingFeeds }} new scholarship announcements to review</a></p>
@endif
@if($alerts->isNotEmpty())
<section class="panel stack" aria-labelledby="new-reviews">
    <h2 id="new-reviews">New scholarships for review</h2>
    @foreach($alerts as $alert)
        <a href="{{ route('review', $alert->id) }}">{{ $alert->title }}</a>
    @endforeach
    <a href="{{ route('reviews') }}">View all pending reviews</a>
</section>
@endif
<a href="/admin/operations">Operations</a><a href="/admin/reviews">Scholarship verification</a>@if(auth()->user()->hasPermission('manage-sources'))<a href="/admin/sources">Trusted sources</a>@endif
@if(session('status'))<x-state>{{ session('status') }}</x-state>@endif
@if($errors->any())<x-state type="error">{{ $errors->first() }}</x-state>@endif
@if(auth()->user()->hasPermission('manage-staff'))
<x-button data-dialog="invite">Invite staff</x-button>
<x-dialog id="invite" title="Invite a staff member">
<form class="stack" action="{{ route('staff.invite') }}" method="post">@csrf
<x-field type="email" name="email" label="Verified staff email" required/>
<x-field name="role" label="Role" :options="['reviewer'=>'Reviewer','administrator'=>'Administrator','super_administrator'=>'Super administrator']" required/>
<label class="row"><input type="checkbox" name="confirm" value="1" required>I verified this operator and role.</label>
<x-dialog-actions><x-button type="submit">Send invitation</x-button></x-dialog-actions></form></x-dialog>
@endif
@if($accounts)
<h2>Accounts</h2>
@foreach($accounts as $account)
<article>
<h3>{{ $account->email }}</h3><p>{{ ucfirst($account->account_status) }}</p>
@if($account->pending_id)
<p>Deletion requested. Check any documented hold with the privacy officer. The student retains final control.</p>
@if($account->reviewed)<p>Review recorded</p>@else
<form method="post" action="{{ route('staff.review-deletion',$account->pending_id) }}">@csrf<x-button secondary type="submit">Record review</x-button></form>
@endif
@endif
@if($account->pending_id && \App\Identity\StudentErasure::held($account->id))
<p>Exceptional retention hold · Review the documented basis with the privacy officer. The student must confirm erasure after release.</p>
@endif
@if($account->id!==auth()->id())
<x-button secondary data-dialog="action-{{ $account->id }}">Manage access</x-button>
<x-dialog id="action-{{ $account->id }}" title="Manage access">
<form action="{{ route('staff.restrict') }}" method="post" class="stack">
@csrf
<input type="hidden" name="account" value="{{ $account->id }}">
<p>{{ $account->email }}</p>
<label>Action<select name="action" required><option value="">Choose an action</option>
<option value="revoke">Revoke sessions</option>
@if($account->account_status==='active')<option value="suspend">Suspend account</option>
@elseif($account->account_status==='suspended')<option value="restore">Restore account</option>@endif
</select></label>
<label class="row"><input type="checkbox" name="confirm" value="1" required>Confirm this account change</label>
<x-dialog-actions><x-button type="submit">Confirm</x-button></x-dialog-actions>
</form></x-dialog>
@endif
</article>
@endforeach
<div class="row">
@if($accounts->previousPageUrl())<a href="{{ $accounts->previousPageUrl() }}">Previous</a>@endif
@if($accounts->nextPageUrl())<a href="{{ $accounts->nextPageUrl() }}">Next</a>@endif
</div>
@endif
@foreach($events as $event)
<p>{{ ucfirst($event->event) }} · {{ Illuminate\Support\Carbon::parse($event->occurred_at)->tz('Asia/Manila')->format('M j, Y H:i T') }}</p>
@endforeach
<x-button data-dialog="logout" secondary>Sign out</x-button>
<x-dialog id="logout" title="Sign out of administration?">
<p>To return, sign in again with your password and a new authenticator code.</p>
<form action="{{ route('logout') }}" method="post">@csrf<x-dialog-actions><x-button type="submit">Sign out</x-button></x-dialog-actions></form>
</x-dialog>
@endguest
</main>
</body>
</html>




