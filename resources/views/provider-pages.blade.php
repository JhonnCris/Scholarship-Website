@if($paused)<p class="notice" role="status">Provider links are temporarily paused for review.</p>@endif
<div class="directory-list">
    @foreach($pages as $key=>$page)
        @php
            $host=parse_url($page['url'],PHP_URL_HOST);
            $marked=in_array($key,$saved,true);
        @endphp
        <article>
            <div class="row spread">
                <span class="listing-type"><x-provider-icon :type="$page['type']" size="20"/>{{ $page['type'] }}</span>
                @if($personal)
                    <form data-inline method="post" action="{{ route('provider.bookmark',$key) }}">@csrf
                        @if($library)<input type="hidden" name="library" value="1">@endif
                        @if(!empty($filters['q']))<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                        @foreach($filters['type']??[] as $id)<input type="hidden" name="type[]" value="{{ $id }}">@endforeach
                        <button class="page-save" type="submit" name="action" value="{{ $marked?'remove':'save' }}" aria-pressed="{{ $marked?'true':'false' }}" aria-label="{{ $marked?'Remove from saved':'Save' }} · {{ $page['title'] }}"><x-icon name="bookmark-simple" :fill="$marked" size="20"/>{{ $marked?'Saved':'Save' }}</button>
                    </form>
                @endif
            </div>
            <h3>{{ $page['title'] }}</h3>
            <p class="muted">{{ $page['provider'] }}</p>
            <footer>
                <span>{{ $host }}</span>
                @if($personal)
                @php($followed=in_array($key,$following,true))
                <form method="post" data-inline action="{{ route('provider.bookmark',$key) }}">@csrf
                @if($library)<input type="hidden" name="library" value="1">@endif
                <x-button secondary name="action" :value="$followed?'unfollow':'follow'" type="submit">{{ $followed?'Unfollow':'Follow provider' }}</x-button>
                </form>@endif
                @unless($paused)
                    <x-button :data-dialog="'visit-'.$key">Visit official page <x-icon name="arrow-square-out" size="16"/></x-button>
                    <x-dialog :id="'visit-'.$key" title="Leaving IskoLink">
                        <p>You’re opening <strong>{{ $host }}</strong> for {{ $page['provider'] }}.</p>
                        <p>Check the address and current application dates. Never share a password or one-time code with someone offering a scholarship.</p>
                        <form action="{{ route('provider.leave',$key) }}" method="post">@csrf
                            <input type="hidden" name="version" value="{{ hash('sha256',$page['url']) }}">
                            <x-dialog-actions><x-button type="submit" name="confirm" value="1">Continue <x-icon name="arrow-square-out" size="16"/></x-button></x-dialog-actions>
                        </form>
                    </x-dialog>
                @endunless
            </footer>
        </article>
    @endforeach
</div>
