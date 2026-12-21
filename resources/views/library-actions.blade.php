<div class="row">
@guest
<x-button data-dialog="signin"><x-icon name="bookmark-simple" size="20"/>Save</x-button>
<x-dialog id="signin" title="Sign in to save scholarships">
<p>Return here after signing in to save this scholarship.</p>
<x-dialog-actions><a class="btn" href="{{ route('login',['scholarship'=>$item->slug]) }}">Sign in</a></x-dialog-actions>
</x-dialog>
@else
@if(auth()->user()->hasVerifiedEmail() && auth()->user()->hasPermission('manage-own-profile'))
@if($saved)
<x-button secondary :data-dialog="'remove-'.$item->id"><x-icon name="bookmark-simple" size="20" fill/>Saved</x-button>
<x-dialog :id="'remove-'.$item->id" title="Remove saved scholarship?">
<p>You can save this scholarship again while it is available.</p>
<form data-inline method="post" action="{{ route('unsave',$item->id) }}">@csrf
<x-dialog-actions><x-button type="submit" name="confirm" value="1">Remove</x-button></x-dialog-actions></form>
</x-dialog>
@else
<form data-inline method="post" action="{{ route('save',$item->slug) }}">@csrf
<x-button type="submit"><x-icon name="bookmark-simple" size="20"/>Save</x-button></form>
@endif
@unless(request()->attributes->has('betaGuest'))
@if(isset($tracked) && $tracked)
<a class="btn secondary" href="/tracker">View tracker</a>
@elseif(in_array($item->availability,['open','upcoming']))
<form method="post" data-inline action="{{ route('tracker.track',$item->slug) }}">@csrf<x-button type="submit" secondary>Add to tracker</x-button></form>
@endif
@endunless
@endif
@endguest
</div>
