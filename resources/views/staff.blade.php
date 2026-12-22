<x-admin :title="auth()->guest() ? 'Admin sign-in' : 'Overview'" :access="auth()->guest()">
@guest
<main id="content" class="stack">
<h1>Admin sign-in</h1>
<p class="muted">Use your staff email and the code from your authenticator app.</p>
<form action="{{ route('staff.login') }}" method="post" class="stack">
@csrf
<x-field type="email" label="Email address" name="email" :value="old('email')" placeholder="you@example.com" autocomplete="username" required/>
<x-field type="password" label="Password" name="password" placeholder="Enter password" autocomplete="current-password" required/>
<x-field type="password" label="Authenticator or recovery code" name="factor" autocomplete="one-time-code" required/>
<x-button type="submit">Sign in</x-button>
</form>
<a href="/login" class="access-back"><x-icon name="arrow-left"/>Student sign-in</a>
</main>
@else
<main id="content" class="stack">
<div class="admin-heading"><div><h1>Overview</h1><p>Manage scholarship reviews and account access.</p></div>
@if(auth()->user()->hasPermission('manage-staff'))<x-button data-dialog="invite">Invite staff</x-button>@endif
</div>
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
<div class="admin-shortcuts">
<a href="/admin/reviews"><x-icon name="clipboard-text"/><span>Review scholarships<small>Check evidence and publish</small></span><x-icon name="arrow-right"/></a>
@if(auth()->user()->hasPermission('manage-sources'))
<a href="/admin/sources"><x-icon name="seal-check"/><span>Review discoveries<small>Check new provider announcements</small></span><x-icon name="arrow-right"/></a>
@endif
</div>
@if(auth()->user()->hasPermission('view-health'))
<a class="usage-link row" href="{{ route('usage') }}"><x-icon name="wallet"/>Free tier usage <small>Render · Prisma · Mailjet</small><x-icon name="arrow-right"/></a>
@endif
@if(session('status'))<x-state>{{ session('status') }}</x-state>@endif
@if($errors->any())<x-state type="error">{{ $errors->first() }}</x-state>@endif
@if(auth()->user()->hasPermission('manage-staff'))
<x-dialog id="invite" title="Invite a staff member">
<form class="stack" action="{{ route('staff.invite') }}" method="post">@csrf
<x-field type="email" name="email" label="Verified staff email" required/>
<x-field name="role" label="Role" :options="['reviewer'=>'Reviewer','administrator'=>'Administrator','super_administrator'=>'Super administrator']" required/>
<label class="row"><input type="checkbox" name="confirm" value="1" required>I verified this operator and role.</label>
<x-dialog-actions><x-button type="submit">Send invitation</x-button></x-dialog-actions></form></x-dialog>
@endif
<div class="admin-columns">
@if($accounts)
<section class="admin-list"><h2>Accounts</h2>
@foreach($accounts as $account)
<article class="admin-user">
<div><h3>{{ $account->email }}</h3><span @class(['account-state','enabled'=>$account->account_status==='active'])>{{ ucfirst($account->account_status) }}</span></div>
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
</section>
@endif
<section class="admin-list"><h2>Account activity</h2>
@forelse($events as $event)
<p class="event-row"><strong>{{ ucfirst($event->event) }}</strong><span>{{ Illuminate\Support\Carbon::parse($event->occurred_at)->tz('Asia/Manila')->format('M j, Y H:i T') }}</span></p>
@empty<p>No account activity yet.</p>@endforelse
</section>
</div>
</main>
@endguest
</x-admin>
