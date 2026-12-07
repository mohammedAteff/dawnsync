@extends('layout')
@section('title', 'Telegram')
@section('content')
    <h1>Telegram</h1>
    <nav class="bot-tabs" aria-label="Telegram settings">
        @foreach($tabs as $key=>$label)
            <a href="/telegram?tab={{ $key }}" @class(['button','primary'=>$tab===$key])
                @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if(!\App\Domains\Notifications\Telegram::webhookUrl())
        <section><h2>Telegram setup</h2><p>Connect your bot in Settings on the hosted HTTPS website.</p></section>
    @elseif($tab==='overview')
        <section class="row">
            <div>
                <h2>{{ $bot ? '@'.$bot->username : 'Connect your own bot' }}</h2>
                <p class="meta">{{ !$bot ? 'Use one private chat for all your accounts.' : (!$bot->enabled ? 'Bot paused' : ($binding?->confirmed_at ? 'Private chat linked' : 'Waiting for chat confirmation')) }}</p>
            </div>
            <a href="/telegram?tab=accounts" class="button primary">{{ $bot ? 'Manage connection' : 'Set up Telegram' }}</a>
        </section>
        <section>
            <h2>Activity</h2>
            <div class="fields">
                <div><h3>Scheduler</h3><p>{{ \App\Scheduling\Tick::healthy($state) ? 'Online' : 'Check scheduler' }}</p>
                    <p class="meta">{{ \App\Support\Clock::show($state->heartbeat) }}</p></div>
                <div><h3>Last delivery</h3><p>{{ ucfirst($history->first()?->status ?? 'No deliveries yet') }}</p>
                    <p class="meta">{{ \App\Support\Clock::show($history->first()?->finished_at) }}</p></div>
                <div><h3>Accounts</h3><p>{{ $accounts->count() }}</p></div>
            </div>
            @if($bot?->enabled && $binding?->confirmed_at)
                <form method="post" action="/telegram/test" class="actions">@csrf<button class="primary">Send test message</button></form>
            @endif
        </section>
    @elseif($tab==='accounts')
        <section id="connection" class="stack">
            <h2>{{ $bot ? '@'.$bot->username : 'Add your bot' }}</h2>
            <p class="meta">{{ !$bot ? 'Step 1 of 3 · Connect a dedicated bot.' : (!$binding?->sender ? 'Step 2 of 3 · Open your private chat and press Start.' : (!$binding->confirmed_at ? 'Step 3 of 3 · Confirm the private chat below.' : 'Choose alerts and command permissions for each account below.')) }}</p>
            @if($binding && !$bot)
                <p>You have a previous chat link. Unlink it to switch to your own bot.</p>
            @else
                @unless($bot)
                    <p>Open <a href="https://t.me/BotFather" target="_blank" rel="noopener noreferrer">@BotFather</a>, send <code>/newbot</code> and paste the token below.</p>
                @endunless
                <form class="actions" method="post" action="/telegram/connect">@csrf
                    <label class="token-field">{{ $bot ? 'Replacement token for this bot' : 'Bot token' }}
                        <input name="bot_token" type="password" required autocomplete="off" maxlength="128" spellcheck="false">
                    </label>
                    <button class="primary">{{ $bot ? 'Update token' : 'Connect bot' }}</button>
                </form>
            @endif
            @if($bot)
                <form method="post" action="/telegram/switch">@csrf
                    <button name="enabled" value="{{ $bot->enabled ? 0 : 1 }}">{{ $bot->enabled ? 'Pause bot' : 'Resume bot' }}</button>
                </form>
                @if($bot->enabled)
                    @if($binding?->confirmed_at)
                        <p class="ok">Private chat linked · {{ $binding->chat }}</p>
                        <form method="post" action="/telegram/test">@csrf<button class="primary">Send test message</button></form>
                    @elseif($binding?->sender && $binding->expires_at > now()->toDateTimeString())
                        <p>Confirm that Telegram user {{ $binding->sender }} is your private chat.</p>
                        <form method="post" action="/settings/telegram/confirm">@csrf<button class="primary">Confirm my chat</button></form>
                    @else
                        @if($binding && $binding->expires_at > now()->toDateTimeString())
                            <p role="status" data-telegram-link-wait>Waiting for Start in your private chat…</p>
                        @endif
                        <form method="post" action="/settings/telegram/start">@csrf<button class="primary">Link my private chat</button></form>
                    @endif
                @endif
            @endif
            @if($binding)
                <form method="post" action="/settings/telegram/unlink">@csrf<button>Unlink chat and clear delivery history</button></form>
            @endif
            @if($bot)
                <details><summary>Remove bot</summary>
                    <p>Removes your saved token, chat link and delivery history.</p>
                    <form method="post" action="/telegram/remove" class="actions">@csrf
                        <label>DawnSync password<input type="password" name="current_password" autocomplete="current-password" required></label>
                        <button>Remove bot</button>
                    </form>
                </details>
            @endif
        </section>
        @forelse($accounts as $item)
            <section id="account-{{ $item->id }}">
                <h2>{{ $item->nickname }}</h2>
                <form class="stack" action="/accounts/{{ $item->id }}/telegram" method="post">@csrf
                    <div class="fields bot-options">
                        @foreach(['started'=>'Warm-up started','reminder'=>'Results & reminders','attention'=>'Failures & sign-in issues','schedule'=>'Schedule changes','usage'=>'Low quota, exhausted limits & resets','commands'=>'Allow commands','controls'=>'Allow warm-up, pause & resume'] as $key=>$label)
                            <label class="inline"><input type="checkbox" name="{{ $key }}" value="1" @checked(\App\Domains\Notifications\Outbox::option($item,$key))>{{ $label }}</label>
                        @endforeach
                    </div>
                    <div><button class="primary">Save account settings</button></div>
                </form>
            </section>
        @empty
            <a class="button primary" href="/accounts">Add account</a>
        @endforelse
    @elseif($tab==='commands')
        <section>
            <h2>Bot commands</h2>
            <p>Send /help for the menu. Use /accounts to switch accounts. Warm-ups and schedule changes require account permission and a second confirmation.</p>
            @if($bot)
                <form class="stack line" method="post" action="/telegram/commands">@csrf
                    <div class="fields bot-options">
                        @foreach($commands as $name=>$label)
                            <label class="inline"><input type="checkbox" name="commands[]" value="{{ $name }}" @checked(in_array($name,$allowed,true)) @disabled($name==='accounts')><span><strong>/{{ $name }}</strong> · {{ $label }}</span></label>
                        @endforeach
                    </div>
                    <div><button class="primary">Save commands</button></div>
                </form>
                <form class="actions" method="post" action="/telegram/menu">@csrf<button>Publish saved Telegram menu</button></form>
            @else
                <div class="actions"><a class="button primary" href="/telegram?tab=accounts">Connect bot</a></div>
            @endif
        </section>
    @else
        <section>
            <h2>Delivery history</h2>
            @forelse($history as $row)
                <div class="row line">
                    <div><strong>{{ $accounts->firstWhere('id',$row->account_id)?->nickname ?? 'Telegram' }} · {{ ucfirst($row->category) }}</strong>
                    <p class="meta">{{ \App\Support\Clock::show($row->finished_at ?? $row->available_at) }} · Attempts {{ $row->attempts }}</p></div>
                    <strong class="{{ $row->status==='delivered' ? 'ok' : 'warn' }}">{{ ucfirst($row->status) }}</strong>
                </div>
            @empty
                <p class="meta">Your first test message or alert will appear here.</p>
            @endforelse
            <div class="actions">
                @if($history->previousPageUrl())<a class="button" href="{{ $history->previousPageUrl() }}">Newer</a>@endif
                @if($history->nextPageUrl())<a class="button" href="{{ $history->nextPageUrl() }}">Older</a>@endif
            </div>
        </section>
    @endif
@endsection
