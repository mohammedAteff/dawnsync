@extends('layout')
@section('title', 'Accounts')
@section('content')
    @php($eligible = $accounts->filter(fn($item) => $cards[$item->id]['eligible']))
    @php($connected = $accounts->whereNotNull('codex_profile'))
    <div class="row account-head" data-live="heading">
        <h1>Accounts</h1>
        <span class="meta">{{ $connected->count() }} of {{ $accounts->count() }} connected</span>
    </div>
    <div class="account-tools" data-live="tools">
        <details class="add-record" @if($accounts->isEmpty() || old('_form')==='add') open @endif>
            <summary class="button primary">Add an account</summary>
            <p class="meta">Choose a nickname, then connect ChatGPT on the account card.</p>
        <form class="actions" method="post" action="/accounts">@csrf<input type="hidden" name="_form" value="add"><label>Nickname<input name="nickname" required
                    maxlength="80" placeholder="Personal" value="{{ old('_form')==='add'?old('nickname'):'' }}"></label><label>Plan
                (optional)<input name="plan" maxlength="80" value="{{ old('_form')==='add'?old('plan'):'' }}"></label><button class="primary">Add account</button>
        </form>
        </details>
        @if($connected->isNotEmpty())
            <form action="/accounts/bulk/refresh" method="post">@csrf
                <button @disabled(!$connected->where('paused',false)->count())>Refresh all</button>
            </form>
            <details class="bulk-warm">
                <summary class="button">Warm up all</summary>
                @if($eligible->isEmpty() || $state->maintenance || $state->claims_paused)
                    <p>No accounts are ready to warm up.</p>
                @else
                    <form method="post" action="/accounts/bulk/warm" class="stack">@csrf
                        <p>Send one request to each listed subscription. This uses allowance on each account.</p>
                        <ul>
                            @foreach($eligible as $item)
                                <li>{{ $item->nickname }}<input type="hidden" name="intents[{{ $item->id }}]" value="{{ \App\Scheduling\WarmUps::intent($item) }}"></li>
                            @endforeach
                        </ul>
                        <button class="primary" name="confirm" value="1">Confirm {{ $eligible->count() }} warm-ups</button>
                    </form>
                @endif
            </details>
        @endif
    </div>
    @if($accounts->isNotEmpty())
        <div data-live="workers">@include('worker-status')</div>
    @endif
    <div class="account-grid">
        @foreach($accounts as $a)
            @php($card = $cards[$a->id])
            <section class="account-card" data-live="account-{{ $a->id }}" id="account-{{ $a->id }}" aria-labelledby="name-{{ $a->id }}">
                <div>
                    @include('subscription', ['account'=>$a,'usage'=>$card['usage'],'connection'=>$card['connection']])
                    @if($card['next'])
                        <p class="meta">Next scheduled run · {{ \App\Support\Clock::show($card['next']->next_at) }}</p>
                    @endif
                    @if($job = $card['latest'])
                        <p class="meta" @if($card['busy']) data-pending @endif>Last request · <a href="/activity?job={{ $job->id }}">#{{ $job->id }} · {{ ucfirst($job->status) }}</a></p>
                    @endif
                </div>
                @if($card['series']->count() > 1)
                    <details>
                        <summary>Usage history</summary>
                        <div class="trend">
                            <strong>Last {{ $card['series']->count() }} readings · remaining</strong>
                            @foreach($card['series'] as $point)
                                <div class="row">
                                    <span>{{ \App\Support\Clock::show($point->observed_at) }}</span>
                                    <span>{{ $point->short_remaining !== null ? 'Session '.$point->short_remaining.'%' : '' }}
                                        {{ $point->weekly_remaining !== null ? 'Weekly '.$point->weekly_remaining.'%' : '' }}</span>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
                <div class="row card-footer">
                    @if(\App\Domains\Notifications\Telegram::webhookUrl())
                        <a class="button" href="/telegram?tab=accounts#{{ $personal ? 'account-'.$a->id : 'connection' }}">{{ $personal ? 'Telegram alerts' : 'Set up Telegram' }}</a>
                    @endif
                    <details class="account-settings" @if(in_array(old('_form'),['usage-'.$a->id,'rename-'.$a->id])) open @endif>
                        <summary class="button">Manage account</summary>
                        @include('account-settings')
                    </details>
                </div>
            </section>
        @endforeach
    </div>
@endsection
