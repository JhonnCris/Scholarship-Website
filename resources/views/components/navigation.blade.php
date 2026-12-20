@props(['items','active','admin'=>false])
<nav @class(['sidebar'=>$admin,'student'=>!$admin]) aria-label="{{ $admin?'Administration':'Main' }}">
@foreach($items as $name=>[$icon,$url])
<a href="{{ $url }}" @if($active===$name) aria-current="page" @endif>
<x-icon :name="$icon" :fill="!$admin && $active===$name"/>{{ $name }}</a>
@endforeach
</nav>
