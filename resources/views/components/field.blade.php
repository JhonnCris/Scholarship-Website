@props(['label','name','options'=>null,'value'=>null])
<label>{{ $label }}
@if($options)
<select name="{{ $name }}" @error($name) aria-invalid="true" aria-describedby="error-{{ $name }}" @enderror {{ $attributes }}>
<option value="">Select an option</option>
@foreach($options as $key=>$text)<option value="{{ $key }}" @selected((string)$value===(string)$key)>{{ $text }}</option>@endforeach
</select>
@else
<input name="{{ $name }}" @error($name) aria-invalid="true" aria-describedby="error-{{ $name }}" @enderror @if($value!==null) value="{{ $value }}" @endif {{ $attributes }}>
@endif
</label>
@error($name)<p id="error-{{ $name }}" role="alert" class="error">{{ $message }}</p>@enderror
