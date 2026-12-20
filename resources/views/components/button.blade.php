@props(['secondary'=>false])
<button {{ $attributes->class(['btn','secondary'=>$secondary])->merge(['type'=>'button']) }}>{{ $slot }}</button>
