@props(['passage'])
@php($fields = json_decode((string) $passage, true))
@if(is_array($fields) && $fields && !array_is_list($fields))
    <dl class="evidence-fields">
        @foreach($fields as $key => $value)
            <div>
                <dt>{{ ucfirst(\Illuminate\Support\Str::snake((string) $key, ' ')) }}</dt>
                <dd>{{ is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</dd>
            </div>
        @endforeach
    </dl>
    <details><summary>Original source text</summary><blockquote>{{ $passage }}</blockquote></details>
@else
    <blockquote>{{ $passage }}</blockquote>
@endif
