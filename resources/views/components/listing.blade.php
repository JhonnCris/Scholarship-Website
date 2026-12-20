@props(['category','title','provider','summary','deadline','details'])
<article>
    <div class="row spread"><small>{{ $category }}</small>{{ $bookmark ?? '' }}</div>
    <h3>{{ $title }}</h3>
    <p class="muted">{{ $provider }}</p>
    <p>{{ $summary }}</p>
    <footer class="row spread"><small class="row"><x-icon name="calendar-blank"/>Deadline: {{ $deadline }}</small>
    <a class="row" href="{{ $details }}">View details <x-icon name="arrow-right"/></a></footer>
</article>
