@props(['id','title'])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="dialog-heading">
        @if($id==='logout')<x-icon name="sign-out"/>@endif
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" class="dialog-close" aria-label="Close dialog" data-dismiss><x-icon name="x" size="20"/></button>
    </div>
    {{ $slot }}
</dialog>
