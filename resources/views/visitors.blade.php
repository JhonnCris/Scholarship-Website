<x-admin title="Visitors">
<main id="content" class="recommendations stack desk">
    <div><h1>Visitors</h1><p>Public site activity as of {{ now('Asia/Manila')->format('M j, Y · g:i A') }} Manila time.</p></div>
    <section class="sheet presence" data-active-url="{{ route('visitors.active', [], false) }}">
        <div>
            <h2>Active now</h2>
            <p>Student site sessions active in the last 2 minutes. Multiple tabs count once.</p>
            <small data-live-status>Updates every 30 seconds</small>
        </div>
        <strong data-active-count aria-live="polite">{{ number_format($active) }}</strong>
    </section>
    <section class="sheet">
        <div class="sheet-head"><h2><x-icon name="user-circle"/>Traffic overview</h2>
            <a class="desk-link" href="{{ route('visitors') }}">Refresh counts</a>
        </div>
        <dl class="catalog-data">
            <div><dt>Visits today</dt><dd>{{ number_format($days[0]['visits'] ?? 0) }}</dd></div>
            <div><dt>Page views today</dt><dd>{{ number_format($days[0]['views'] ?? 0) }}</dd></div>
            <div><dt>Visits in 7 days</dt><dd>{{ number_format($days->sum('visits')) }}</dd></div>
            <div><dt>Page views in 7 days</dt><dd>{{ number_format($days->sum('views')) }}</dd></div>
        </dl>
    </section>
    <section class="sheet">
        <div class="sheet-head"><h2>Last 7 days</h2><span class="tag">Manila time</span></div>
        <table class="traffic" aria-label="Daily public site traffic">
            <thead><tr><th scope="col">Date</th><th scope="col">Visits</th><th scope="col">Page views</th></tr></thead>
            <tbody>
            @foreach($days as $day)
                <tr>
                    <th scope="row">{{ $loop->first ? 'Today' : $day['date']->format('D, M j') }}</th>
                    <td>
                        <meter aria-hidden="true" min="0" max="{{ max(1,$days->max('visits')) }}" value="{{ $day['visits'] ?? 0 }}"></meter>
                        {{ isset($day['visits']) ? number_format($day['visits']) : '—' }}
                    </td>
                    <td>{{ isset($day['views']) ? number_format($day['views']) : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="service-note">One browser session counts as one visit per day. Reloads add page views. A dash means no count was recorded. Clearing the cache can reset these totals.</p>
    </section>
    <p>Includes the home page, search, scholarship listings, provider directory, help and policies. Staff sessions and recognized bots are excluded. Visits are estimates and can include repeat visitors.</p>
</main>
</x-admin>
