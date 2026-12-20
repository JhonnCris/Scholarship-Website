<x-dialog id="logout" title="Sign out?"><p>You’ll need to sign in again on this device. Your saved scholarships and application progress will stay in your account.</p>
<form action="{{ route('logout') }}" method="post">@csrf<x-dialog-actions><x-button type="submit">Sign out</x-button></x-dialog-actions></form></x-dialog>
