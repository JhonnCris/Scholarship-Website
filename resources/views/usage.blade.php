<x-admin title="Free tier usage">
<main id="content" class="recommendations stack desk">
    <div>
        <h1>Free tier usage</h1>
        <p>{{ now('UTC')->format('F Y') }} · Calendar month in UTC. Warnings start at 80% and become critical at 95%.</p>
    </div>
    @if(session('status'))<x-state>{{ session('status') }}</x-state>@endif
    @if($errors->any())<x-state type="error">{{ $errors->first() }}</x-state>@endif
    @php
        $links = ['Render'=>'https://dashboard.render.com/billing#included-usage','Prisma'=>'https://console.prisma.io/','Mailjet'=>'https://app.mailjet.com/'];
        $notes = [
            'Render'=>'Estimated web time counts up to 15 minutes between requests. Bandwidth counts Laravel responses before compression. Static files, other services and builds are excluded.',
            'Prisma'=>'Operations count SQL queries from web requests. Scheduled tasks, other clients and other databases are excluded. Size covers this database only.',
            'Mailjet'=>'Sent messages for the connected API key. Statistics refresh on page load every 10 minutes and may lag. Provider billing periods can differ.',
        ];
    @endphp
    <p>Estimates can miss usage. Check provider totals before relying on remaining capacity.
    @if($sample) Local counters started {{ date('M j, H:i', $sample['start']) }} UTC and can reset on restart or deployment.@endif</p>
    @foreach($groups as $provider=>$meters)
    <section class="sheet">
        <div class="sheet-head"><h2>{{ $provider }}</h2><a class="desk-link" target="_blank" rel="noopener noreferrer" href="{{ $links[$provider] }}">Open {{ $provider }} <x-icon name="arrow-square-out" size="16"/></a></div>
        <div class="usage-grid">
        @foreach($meters as $meter)
            @php
                $percent = $meter['percent'];
                $precision = $meter['unit']==='GB'?3:($meter['unit']==='h'?1:0);
                $level = $percent===null?'missing':($percent>=95?'critical':($percent>=80?'warning':'normal'));
            @endphp
            <div class="usage-meter {{ $level }}">
                <h3>{{ $meter['label'] }}</h3>
                <div><strong>{{ $percent===null?'—':number_format($meter['value'],$precision) }}</strong> / {{ number_format($meter['limit']) }} {{ $meter['unit'] }}</div>
                @if($percent!==null)
                    <progress aria-label="{{ $meter['label'] }}" max="100" value="{{ min(100,$percent) }}"></progress>
                    <b>{{ $percent }}% used{{ $percent>=100?' · At limit':($percent>=95?' · Critical':($percent>=80?' · Near limit':'')) }}</b>
                @else
                    <b>Check {{ $provider }}</b>
                @endif
                <small>{{ $meter['source'] }}@if($meter['at']) · {{ gmdate('M j, H:i',$meter['at']) }} UTC @endif</small>
            </div>
        @endforeach
        </div>
        <p class="usage-note">{{ $notes[$provider] }}</p>
    </section>
    @endforeach
    @if(auth()->user()->hasRole('super_administrator'))
    <details class="sheet">
        <summary>Update provider readings</summary>
        <form action="{{ route('usage.save') }}" method="post" class="stack">
            @csrf
            <p>Enter current month totals from Render Billing and Prisma Usage. Blank fields keep previous readings. Sign in within five minutes before saving.</p>
            <div class="usage-grid">
            @foreach(['hours'=>'Render hours','bandwidth'=>'Render bandwidth (GB)','build'=>'Render build minutes','operations'=>'Prisma operations'] as $key=>$label)
                <label>{{ $label }}<input type="number" min="0" step="{{ $key==='operations'?'1':'any' }}" name="{{ $key }}" value="{{ old($key) }}" placeholder="{{ $saved[$key]['value']??'Enter total' }}"></label>
            @endforeach
            </div>
            <x-button type="submit">Save readings</x-button>
        </form>
    </details>
    @endif
</main>
</x-admin>
