@extends('layout')
@section('title', 'Settings')
@section('content')<h1>
        Settings</h1>
    <section>
        <h2>Profile & preferences</h2>
        <p class="meta">Signed in as {{ $u->username }}</p>
        <form class="stack" method="post" action="/settings">@csrf<div class="fields">
                @foreach (['display_name' => 'Display name', 'email' => 'Email (optional)'] as $key => $label)
                    <label>{{ $label }}<input type="{{ $key === 'email' ? 'email' : 'text' }}"
                            name="{{ $key }}" value="{{ old($key, $u->$key) }}"></label>
                @endforeach
                @include('timezone', ['selectedZone'=>old('timezone', $u->timezone)])
                @foreach (['theme' => ['system', 'light', 'dark'], 'clock' => ['24', '12']] as $key => $options)
                    <label>{{ ucfirst($key) }}<select name="{{ $key }}">
                            @foreach ($options as $option)
                                <option @selected(($u->preferences[$key] ?? $options[0]) == $option) value="{{ $option }}">
                                    {{ ucfirst($option) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                @foreach (['time' => 'Default warm-up', 'wake' => 'Default wake-up'] as $key => $label)
                    <label>{{ $label }}<input type="time" name="{{ $key }}" required
                            value="{{ $u->preferences[$key] ?? ($key === 'time' ? '04:00' : '08:00') }}"></label>
                @endforeach
                <label>Default estimated window (minutes)<input type="number" min="1" max="1440" name="window_minutes" value="{{ old('window_minutes',$u->preferences['window_minutes']??'') }}"></label>
                <label>Default time remaining at wake-up (minutes)<input type="number" min="0" max="1440" name="remaining_minutes" value="{{ old('remaining_minutes',$u->preferences['remaining_minutes']??60) }}"></label>
            </div>
            @if($installation && !$personal && ($binding || \App\Domains\Notifications\Telegram::canManage($u,$installation)))
            <fieldset>
                <legend>Telegram preferences</legend>
                <input type="hidden" name="telegram_preferences" value="1">
                <div class="fields">
                    @foreach (['commands' => 'Read commands', 'controls' => 'Schedule controls', 'reminder' => 'Warm-up notifications', 'attention' => 'Action required', 'schedule' => 'Schedule changes', 'service' => 'Service alerts'] as $key => $label)
                        <label class="inline"><input type="checkbox" name="{{ $key }}" value="1"
                                @checked(\App\Domains\Notifications\Outbox::enabled($u, $key))>{{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            @endif
            <button class="primary">Save preferences</button>
        </form>
    </section>
    <section id="telegram">
        <h2>Telegram connection</h2>
        @if(!$installation)
            <p>Telegram is off on this site. Warm-ups still appear on your dashboard.</p>
            <p>Connect your bot in Settings on the hosted HTTPS website.</p>
        @elseif($personal || (!$binding && !\App\Domains\Notifications\Telegram::canManage($u,$installation)))
            <a class="button primary" href="/telegram?tab=accounts">{{ $personal ? 'Manage Telegram' : 'Connect your own bot' }}</a>
        @else
            <div class="actions"><a class="button primary" href="/telegram?tab=accounts">Personal bot settings</a></div>
            @if($installation->username)
                @if($installation->transport==='webhook')
                    <p class="ok">Connected to {{ '@'.$installation->username }}.</p>
                @else
                    <p class="warn">Reconnect {{ '@'.$installation->username }} to activate its hosted webhook.</p>
                @endif
            @endif
            @if(\App\Domains\Notifications\Telegram::canManage($u,$installation))
                @if($u->admin && session('mfa_until',0)<=time())
                    <div class="actions"><a class="button primary" href="/operator/verify?for=telegram">Verify operator access to manage the bot</a></div>
                @else
                    @if($installation->username)<details><summary>Update bot token</summary>@endif
                    <form class="actions" method="post" action="/settings/telegram/connect">@csrf
                        <label>Bot token<input name="bot_token" type="password" autocomplete="off" spellcheck="false" maxlength="128" required></label>
                        <button class="primary">{{ $installation->username ? 'Update token' : 'Connect bot' }}</button>
                    </form>
                    <p class="small">Use the token from BotFather for this installation’s bot.</p>
                    @if($installation->username)</details>@endif
                @endif
            @endif
            @if ($binding?->confirmed_at)
                <p class="ok">Private chat linked.</p>
            @elseif($binding?->sender && $binding->expires_at > now()->toDateTimeString())
                <p>Confirm only if this is your private chat · {{ $binding->chat }}</p>
                <form method="post" action="/settings/telegram/confirm">@csrf<button class="primary">Confirm my
                    chat</button></form>@else<p>
                    {{ \App\Domains\Notifications\Telegram::ready() ? 'Link your private chat to receive warm-ups and use the bot menu.' : (\App\Domains\Notifications\Telegram::canManage($u,$installation) ? 'Connect the bot to link your private chat.' : 'Your installation owner can connect a bot here.') }}
                </p>
                @if($binding && !$binding->sender && $binding->expires_at > now()->toDateTimeString())
                    <p data-telegram-link-wait role="status">Waiting for Start in your private chat…</p>
                @endif
                @if (\App\Domains\Notifications\Telegram::ready())
                    <form method="post" action="/settings/telegram/start">@csrf<button>Get linking code</button>
                    </form>
                @endif
            @endif
            @if ($binding)
                <form class="actions" method="post" action="/settings/telegram/unlink">@csrf<button>Unlink or
                        cancel</button></form>
            @endif
        @endif
    </section>
    <section>
        <h2>Account security</h2>
        @foreach (['password' => 'Change password', 'codes' => 'Replace recovery codes', 'delete' => 'Delete my DawnSync profile'] as $action => $label)
            @if ($action !== 'delete' || !$u->admin)
                <details>
                    <summary>{{ $label }}</summary>
                    <form class="stack" method="post" action="/settings/security/{{ $action }}">
                        @csrf<label>Current password<input required type="password" name="current_password"
                                autocomplete="current-password"></label>
                        @if ($action === 'password')
                            <div class="fields">
                                @foreach (['password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $key => $text)
                                    <label>{{ $text }}<input required minlength="12" type="password"
                                            name="{{ $key }}" autocomplete="new-password"></label>
                                @endforeach
                            </div>
                        @elseif($action === 'delete')
                            <p>Deleting your profile removes your accounts, warm-ups, history and Telegram
                                binding permanently.</p>
                        @endif
                        <button>
                            {{ $label }}</button>
                    </form>
                </details>
            @endif
        @endforeach
</section>@endsection
