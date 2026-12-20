@props(['id','title'])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <h2 id="{{ $id }}-title">{{ $title }}</h2>
    {{ $slot }}
    <form method="dialog"><x-button type="submit" secondary autofocus>Cancel</x-button></form>
</dialog>
