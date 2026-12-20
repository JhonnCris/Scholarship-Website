@props(['category','title','provider','summary','deadline','details','type'=>null,'qualification'=>null])
<article>
    <div class="row spread"><small class="listing-type">@if($type)<x-provider-icon :type="$type" size="20"/>@endif{{ $category }}</small>{{ $bookmark ?? '' }}</div>
    <h3>{{ $title }}</h3>
    <p class="muted">{{ $provider }}</p>
    <p>{{ $summary }}</p>
    @if($qualification)<p class="muted study-rule"><x-icon name="graduation-cap" size="16"/>{{ $qualification }}</p>@endif
    <footer class="row spread"><small class="row"><x-icon name="calendar-blank"/>Deadline: {{ $deadline }}</small>
    <a class="row" href="{{ $details }}">View details <x-icon name="arrow-right"/></a></footer>
</article>
