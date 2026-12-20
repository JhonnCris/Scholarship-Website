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
<p>Your application tracker will stay unchanged.</p>
<form method="post" action="{{ route('unsave',$item->id) }}">@csrf
<x-dialog-actions><x-button type="submit" name="confirm" value="1">Remove</x-button></x-dialog-actions></form>
</x-dialog>
@else
<form method="post" action="{{ route('save',$item->slug) }}">@csrf
<x-button type="submit"><x-icon name="bookmark-simple" size="20"/>Save</x-button></form>
@endif
@if($item->tracked??false)
<a class="btn secondary" href="{{ route('planner',$item->id) }}"><x-icon name="list-checks" size="20"/>Open checklist</a>
@else
<x-button secondary :data-dialog="'track-'.$item->id"><x-icon name="clipboard-text" size="20"/>Track application</x-button>
<x-dialog :id="'track-'.$item->id" title="Track this application?">
<p>Create a private checklist, set reminders and record your progress. Apply directly with the provider. Tracking does not submit an application.</p>
<form method="post" action="{{ route('track',$item->slug) }}">@csrf
<x-dialog-actions><x-button type="submit">Add to tracker</x-button></x-dialog-actions></form>
</x-dialog>
@endif
@endif
@endguest
</div>
