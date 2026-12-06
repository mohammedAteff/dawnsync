@extends('layout')
@section('title', 'Administration')
@section('content')<h1>
        Administration</h1>
    <section>
        <h2>Service health</h2>
        <div class="fields">
            @foreach ($counts as $key => $count)
                <p><strong class="value">{{ $count }}</strong> {{ $key }}</p>
            @endforeach
        </div>
        <p>Last start · {{ \App\Support\Clock::show($state->tick_started_at) }}<br>Last completed · {{ \App\Support\Clock::show($state->heartbeat) }}<br>Last recovery ·
            {{ \App\Support\Clock::show($state->recovered_at) }}<br>Database available · Telegram
            {{ \App\Domains\Notifications\Telegram::ready() ? 'configured' : 'unconfigured' }} · DawnSync
            {{ config('dawn.version') }} · Cron {{ config('dawn.precision') }} min</p>
    </section>
    <section>
        <h2>Installation settings</h2>
        <form class="stack" method="post" action="/admin">@csrf<input type="hidden" name="action" value="settings">
            <div class="fields">
                @foreach (['registration' => 'Open registration', 'claims_paused' => 'Pause new runs', 'maintenance' => 'Maintenance'] as $key => $label)
                    <label class="inline"><input type="checkbox" name="{{ $key }}" value="1"
                            @checked($state->$key)>{{ $label }}</label>
                @endforeach
                <label>
                    Schedule limit per user<input type="number" min="1" max="100" required
                        name="schedule_limit" value="{{ $state->schedule_limit }}"></label><label>History
                    retention (days)<input type="number" required min="7" max="365"
                        name="retention_days" value="{{ $state->retention_days }}"></label>
            </div><button>Save installation settings</button>
        </form>
    </section>
    <section>
        <h2>Users</h2>
        <form class="inline" method="get"><label>Username prefix<input name="q"
                    value="{{ request('q') }}"></label><button>Search</button></form>
        @foreach ($users as $member)
            <div class="line"><strong>{{ $member->username }}</strong> ·
                {{ $member->admin ? 'Operator' : ($member->suspended ? 'Suspended' : 'Active') }}@unless ($member->admin)
                <form class="actions" method="post" action="/admin">@csrf<input type="hidden" name="target"
                        value="{{ $member->id }}"><button name="action"
                        value="{{ $member->suspended ? 'reactivate' : 'suspend' }}">{{ $member->suspended ? 'Reactivate' : 'Suspend' }}</button><button
                        name="action" value="revoke">Revoke sessions</button><label>Schedule limit<input
                            type="number" min="1" max="100" name="schedule_limit"
                            value="{{ $member->schedule_limit ?? $state->schedule_limit }}"></label><button
                        name="action" value="limit">Set limit</button></form>
            @endunless
        </div>
    @endforeach
    <div class="actions">
        @if ($users->previousPageUrl())
            <a href="{{ $users->previousPageUrl() }}">Previous</a>
            @endif @if ($users->nextPageUrl())
                <a href="{{ $users->nextPageUrl() }}">Next</a>
            @endif
    </div>
</section>
<section>
    <h2>Runs and deliveries needing attention</h2>
    @forelse($missed as $job)
        <p>Job #{{ $job->id }} · {{ $job->status }} ·
        {{ \App\Support\Clock::show($job->scheduled_at) }}</p>@empty<p>No recorded run failures.</p>
        @endforelse @forelse($failures as $item)
            <p>Delivery #{{ $item->id }} · {{ $item->status }} ·
                {{ \App\Support\Clock::show($item->available_at) }}</p>@empty<p>No outstanding delivery
                    issues.</p>
            @endforelse
    </section>
    <section>
        <h2>Recent operator changes</h2>
        @forelse($events as $event)
        <p>{{ \App\Support\Clock::show($event->at) }} · {{ $event->event }}</p>@empty<p>No changes recorded.
            </p>
        @endforelse
</section>@endsection
