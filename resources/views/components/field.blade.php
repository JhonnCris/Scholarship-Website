@props(['label','name','options'=>null,'value'=>null])
<label>{{ $label }}
@if($options)
<select name="{{ $name }}" {{ $attributes }}>
<option value="">Select an option</option>
@foreach($options as $key=>$text)<option value="{{ $key }}" @selected((string)$value===(string)$key)>{{ $text }}</option>@endforeach
</select>
@else
<input name="{{ $name }}" @if($value!==null) value="{{ $value }}" @endif {{ $attributes }}>
@endif
</label>
@error($name)<x-state type="error">{{ $message }}</x-state>@enderror
