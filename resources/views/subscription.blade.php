@php($connection = \App\Http\Subscription::status($a))
<div class="line" id="subscription" data-account="{{ $a->id }}" data-state="{{ $connection['state'] }}" data-sync="{{ $a->usage_status }}">
    <h3>ChatGPT subscription</h3>
    @if ($a->codex_profile)
        <p class="ok">{{ $a->codex_identity ?: 'Subscription connected' }}</p>
        <p class="meta">Usage refreshes every 15 minutes and after warm-ups.</p>
        <div class="actions">
            <form method="post" action="/accounts/{{ $a->id }}/subscription/refresh">@csrf
                <button @disabled($a->paused || $a->usage_status === 'queued')>{{ $a->usage_status === 'queued' ? 'Refresh queued' : 'Refresh usage' }}</button>
            </form>
            <a class="button primary" href="/scheduler?account={{ $a->id }}&amp;action=codex#editor">Automate warm-ups</a>
        </div>
        @if(in_array($a->usage_status,['refresh failed','limits unavailable']))
            <p class="warn">Latest sync · {{ $a->usage_status }}. Retrying in five minutes.</p>
        @endif
    @elseif(in_array($connection['state'],['queued','starting','waiting','delayed']))
        @if ($connection['code'])
            <p>Enter this code on OpenAI’s sign-in page for <strong>{{ $a->nickname }}</strong>.</p>
            <p class="value"><code>{{ $connection['code'] }}</code></p>
            <div class="actions"><a class="button primary" href="https://auth.openai.com/codex/device" target="_blank" rel="noopener noreferrer">Open OpenAI sign-in</a></div>
        @elseif ($connection['state'] === 'delayed')
            <p class="warn" role="status">The sign-in worker is delayed. This page will keep checking until the request expires.</p>
        @else
            <p role="status">Getting your sign-in code. The worker checks every minute.</p>
        @endif
        <form class="actions" method="post" action="/accounts/{{ $a->id }}/subscription/cancel">@csrf<button>Cancel sign-in</button></form>
    @else
        @if($connection['state']==='failed')<p class="warn">Sign-in ended. Check device code access in ChatGPT Security and try again.</p>@endif
        <p class="meta">Sign in on OpenAI to sync your limits and run approved warm-ups using your subscription.</p>
        <form class="actions" method="post" action="/accounts/{{ $a->id }}/subscription/connect">@csrf<button class="primary">Connect ChatGPT</button></form>
    @endif
</div>
