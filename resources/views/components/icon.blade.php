@props(['name','fill'=>false,'size'=>24])
@php
    abort_unless(preg_match('/^[a-z-]+$/D', $name), 400);
    $asset = $fill ? "fill/$name-fill" : "regular/$name";
@endphp
<span aria-hidden="true" class="icon size-{{ $size }}">{!! file_get_contents(resource_path("icons/$asset.svg")) !!}</span>
