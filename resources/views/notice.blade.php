<x-site :active="$terms?'Terms and Conditions':'Privacy Notice'">
    <main class="wrap policy-page">
        @if(app()->environment('staging'))<a class="browse-link" href="/">Back to home</a>@else<a class="browse-link" href="{{ route('register') }}"><x-icon name="arrow-left" size="16"/>Back to registration</a>@endif
        <article class="panel">
            @include('legal-text')
        </article>
    </main>
</x-site>
