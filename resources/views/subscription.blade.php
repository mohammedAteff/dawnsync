<div class="subscription">
    <div class="row">
        <h2 id="name-{{ $a->id }}">{{ $a->nickname }}</h2>
        <span @class(['status-pill','ok'=>$a->codex_profile && !$a->paused && !$a->sync_issue])>
            {{ $a->paused ? 'Paused' : ($a->codex_profile ? ($a->sync_issue ? 'Check connection' : 'Connected') : 'Manual') }}
        </span>
    </div>
    @if($a->codex_profile)
        <p class="meta">{{ $a->codex_identity ?: 'ChatGPT' }} @if($a->plan) · {{ $a->plan }} @endif</p>
        <div class="quick-actions">
            <form method="post" action="/accounts/{{ $a->id }}/warm-up">@csrf
                <input type="hidden" name="intent" value="{{ \App\Scheduling\WarmUps::intent($a) }}">
                <button class="primary" @disabled(!$card['eligible'] || $state->maintenance || $state->claims_paused)>{{ $card['busy'] ? 'Warm-up pending' : 'Send warm-up' }}</button>
            </form>
            <form method="post" action="/accounts/{{ $a->id }}/subscription/refresh">@csrf
                <button @if($a->usage_status==='queued') data-pending @endif @disabled($a->paused || $a->usage_status==='queued')>{{ $a->usage_status==='queued' ? 'Refresh queued' : 'Refresh usage' }}</button>
            </form>
        </div>
        @if($a->sync_issue === 'sign-in required')
            <p class="warn">ChatGPT needs a new sign-in. The last usage reading may be out of date.</p>
            <details>
                <summary>Reconnect ChatGPT</summary>
                <p>This clears the old profile and its synced usage. Review your schedules and enable automatic warm-ups again after signing in.</p>
                <form method="post" class="actions" action="/accounts/{{ $a->id }}/reconnect">@csrf
                    <input type="hidden" name="enrollment" value="{{ hash('sha256',$a->codex_profile) }}">
                    <label>DawnSync password<input name="current_password" type="password" autocomplete="current-password" required></label>
                    <button class="primary">Disconnect and sign in again</button>
                </form>
            </details>
        @elseif(in_array($a->usage_status,['refresh failed','limits unavailable']))
            <p class="warn">Latest sync · {{ $a->usage_status }}. Retrying in five minutes.</p>
        @endif
        @include('usage')
        <form method="post" action="/accounts/{{ $a->id }}/subscription/automatic" class="row reset-option">@csrf
            <input type="hidden" name="enrollment" value="{{ hash('sha256',$a->codex_profile) }}">
            <input type="hidden" name="enabled" value="{{ $a->auto_warmup ? 0 : 1 }}">
            <span>Warm up after reset</span>
            <button class="switch" role="switch" aria-checked="{{ $a->auto_warmup ? 'true':'false' }}"
                aria-label="{{ $a->auto_warmup ? 'Disable reset warm-ups' : 'Enable reset warm-ups' }}">{{ $a->auto_warmup ? 'On' : 'Off' }}</button>
        </form>
        <p class="small">One request in the first five minutes of a fresh window. Uses subscription allowance.</p>
        <a class="button" href="/scheduler?account={{ $a->id }}&amp;action=codex#editor">Schedule warm-ups</a>
    @elseif(in_array($connection['state'],['queued','starting','waiting','delayed']))
        <span data-pending></span>
        @if ($connection['code'])
            <p>Enter this code on OpenAI’s sign-in page for <strong>{{ $a->nickname }}</strong>.</p>
            <p class="value"><code>{{ $connection['code'] }}</code></p>
            <div class="actions"><a class="button primary" href="https://auth.openai.com/codex/device" target="_blank" rel="noopener noreferrer">Open OpenAI sign-in</a></div>
        @elseif ($connection['state'] === 'delayed')
            <p class="warn" role="status">The sign-in worker is delayed. This page will keep checking until the request expires.</p>
        @else
            <p role="status">Getting your sign-in code. This card updates automatically.</p>
        @endif
        <form class="actions" method="post" action="/accounts/{{ $a->id }}/subscription/cancel">@csrf<button>Cancel sign-in</button></form>
    @else
        @if($connection['state']==='duplicate')<p class="warn">This ChatGPT account is already linked. Sign in with a different account.</p>@endif
        @if($connection['state']==='failed')<p class="warn">Sign-in ended. Check device code access in ChatGPT Security and try again.</p>@endif
        <p class="meta">Sign in on OpenAI to sync your limits and run approved warm-ups using your subscription.</p>
        <form class="actions" method="post" action="/accounts/{{ $a->id }}/subscription/connect">@csrf<button class="primary">Connect ChatGPT</button></form>
    @endif
    @unless($a->codex_profile)<a class="button" href="/scheduler?account={{ $a->id }}">Plan warm-up</a>@endunless
</div>
