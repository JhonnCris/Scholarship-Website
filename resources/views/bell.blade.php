@if(auth()->user()?->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
<a class="row" href="/notifications" aria-label="Notifications" @if(request()->routeIs('inbox')) aria-current="page" @endif><x-icon name="bell-simple" :fill="request()->routeIs('inbox')"/></a>
@endif
