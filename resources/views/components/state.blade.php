@props(['type'=>'empty'])
<p role="{{ $type==='error'?'alert':'status' }}" class="{{ $type }}">{{ $slot }}</p>
