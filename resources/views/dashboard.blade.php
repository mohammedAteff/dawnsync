@extends('layout')
@section('title', 'Dashboard')
@section('content')
    <h1>Dashboard</h1>
    @php($healthy = \App\Scheduling\Tick::healthy($state))
    <section>
        <div class="row">
            <div>
                <h2>Scheduler health</h2><strong
                    class="{{ $healthy && !$state->maintenance && !$state->claims_paused ? 'ok' : 'warn' }}">{{ $state->maintenance ? 'Maintenance' : ($state->claims_paused ? 'New runs paused' : ($healthy ? 'Online' : ($state->tick_token ? 'Latest tick has not completed' : ($state->heartbeat ? 'Scheduler overdue' : 'Awaiting first tick')))) }}</strong>
            </div>
            <p class="meta">Last start · {{ \App\Support\Clock::show($state->tick_started_at) }}<br>Last completed · {{ \App\Support\Clock::show($state->heartbeat) }}</p>
        </div>
        @unless($healthy)<p>Check the hosting cron command, PHP binary and cron log, then verify a due dashboard post.</p>@endunless
        <div class="line">{{ $accounts->count() }} accounts · {{ $accounts->whereNotNull('codex_profile')->count() }} connected ·
            {{ $schedules->where('status', 'active')->count() }} active schedules</div>
    </section>
    @if ($account)
        <section>
            <div class="row">
                <div>
                    <h2>{{ $account->nickname }}</h2>
                    <p class="meta">{{ $account->codex_profile ? 'Subscription connected' : 'Manual account' }} · {{ $account->paused ? 'Paused' : ($account->codex_profile ? 'Available for warm-ups' : 'Reminders only') }}
                    </p>
                </div>
                @if ($accounts->count() > 1)
                    <form class="inline" method="get"><label>Account<select name="account">
                                @foreach ($accounts as $a)
                                    <option value="{{ $a->id }}" @selected($a->id === $account->id)>
                                        {{ $a->nickname }}</option>
                                @endforeach
                            </select>
                        </label><button class="primary">Show</button></form>
                @endif
            </div>
            @include('usage')
        </section>
        <div class="grid dashboard-runs">
            <section>
                <h2>Next warm-up</h2>
                @if ($next)
                    @php($rule = json_decode($next->rule, true))@php($occ = \App\Scheduling\Calendar::next($rule, new DateTimeImmutable($next->next_at . ' UTC -1 second')))
                    <p class="value">{{ \App\Support\Clock::show($next->next_at, $rule['timezone']) }}</p>
                    <p>Wake-up {{ \App\Support\Clock::show($occ['wake'] ?? null, $rule['timezone']) }}</p>
                    @include('schedule-action', [
                        's' => $next,
                        'action' => 'pause',
                        'label' => 'Pause schedule',
                    ])
                @elseif($pending)
                    <p class="warn">Awaiting approval</p>
                    <a class="button primary" href="/scheduler?preview={{ $pending->id }}#preview-{{ $pending->id }}">Review schedule</a>
                @elseif($account->paused)
                    <p class="warn">Account paused.</p>
                    <a class="button primary" href="/accounts?account={{ $account->id }}">Manage account</a>
                @elseif($paused=$schedules->where('account_id',$account->id)->firstWhere('status','paused'))
                    <p class="warn">Schedule paused.</p>
                    @include('schedule-action',['s'=>$paused,'action'=>'resume','label'=>'Resume approved schedule'])
                @else
                    <p>No approved warm-up.</p>
                    <a class="button primary" href="/scheduler?account={{ $account->id }}">Plan a warm-up</a>
                @endif
            </section>
            <section>
                <h2>Last run</h2>
                @if ($latest)
                    <p class="value">{{ ucfirst($latest->status) }}</p>
                    <p>{{ $latest->result }}</p>
                    <p class="meta">{{ \App\Support\Clock::show($latest->finished_at) }}</p>
                    <a class="button primary" href="/activity?job={{ $latest->id }}">View job #{{ $latest->id }}</a>
                @else
                    <p>No runs recorded for this account.</p>
                @endif
            </section>
        </div>
    @else<section>
            <h2>Add your first account</h2>
            <p>Give your manual account a nickname to start planning warm-ups.</p>
            <div class="actions"><a class="button primary" href="/accounts">Add account</a></div>
        </section>
    @endif
    @if ($installation)
        @php($ready = \App\Domains\Notifications\Telegram::ready())
        @php($canManage = \App\Domains\Notifications\Telegram::canManage($u, $installation))
        <section class="row">
            <div>
                <h2>Telegram</h2>
                @if (!$ready)
                    <p>{{ $canManage ? 'No bot configured.' : 'The site owner needs to connect a bot first.' }}</p>
                @else
                    <p>{{ $binding?->confirmed_at ? 'Private chat linked' : 'Private chat not linked' }}</p>
                    @if ($delivery)
                        <p class="meta">Latest warm-up delivery · {{ $delivery->status }}</p>
                    @endif
                @endif
            </div>
            @if ($ready || $canManage)
                <a class="button primary" href="/settings#telegram">{{ !$ready ? 'Set up Telegram' : ($binding?->confirmed_at ? 'Manage Telegram' : 'Link private chat') }}</a>
            @endif
        </section>
    @endif
@endsection
