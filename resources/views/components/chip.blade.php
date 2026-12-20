@props(['selected'=>false])
<button aria-pressed="{{ $selected?'true':'false' }}" {{ $attributes->class(['chip']) }}>{{ $slot }}</button>
