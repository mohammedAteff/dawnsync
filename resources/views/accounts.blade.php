@extends('layout')
@section('title', 'Accounts')
@section('content')
    <h1>Accounts</h1>
    <section>
        <h2>Add an account</h2>
        <p class="small">{{ \App\Provider\ManualProvider::AVAILABILITY }}</p>
        <form class="actions" method="post" action="/accounts">@csrf<input type="hidden" name="_form" value="add"><label>Nickname<input name="nickname" required
                    maxlength="80" placeholder="Personal" value="{{ old('_form')==='add'?old('nickname'):'' }}"></label><label>Plan
                (optional)<input name="plan" maxlength="80" value="{{ old('_form')==='add'?old('plan'):'' }}"></label><button class="primary">Add account</button>
        </form>
    </section>
    @foreach ($accounts as $a)
        <section>
            <div class="row">
                <div>
                    <h2>{{ $a->nickname }}</h2>
                    <p class="meta">{{ $a->codex_profile ? 'Subscription connected' : \App\Provider\ManualProvider::NAME }}
                        @if(filled($a->plan)) · {{ $a->plan }} @endif
                        @if($a->paused) · Paused @endif</p>
                </div>
                @if ($a->id !== $account?->id)
                    <a class="button primary" href="/accounts?account={{ $a->id }}">Select account</a>
                @elseif ($accounts->count() > 1)
                    <span class="badge">Selected</span>
                @endif
            </div>
            @if ($a->id === $account?->id)
                @if ($a->codex_profile)
                    <form method="post" action="/accounts/{{ $a->id }}/warm-up">@csrf
                        <input type="hidden" name="intent" value="{{ \App\Scheduling\WarmUps::intent($a) }}">
                        <p class="meta">Reviewed enrollment · {{ substr(hash('sha256',$a->codex_profile),0,10) }}</p>
                        <button class="primary" @disabled($a->paused || $state->maintenance || $state->claims_paused)>Send warm-up</button>
                        <p class="small">Queues a morning brief using this subscription. Keep the job receipt. The next cron check normally runs within {{ config('dawn.precision') }} min.</p>
                    </form>
                    <details><summary>Disconnect subscription</summary>
                    <form class="actions" method="post" action="/accounts/{{ $a->id }}/disconnect">@csrf
                    <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
                    <button>Disconnect and pause Codex plans</button></form></details>
                @else
                    <details><summary>Connect ChatGPT subscription (host operator)</summary><p>On the DawnSync host, run <code>php artisan dawn:connect {{ $u->username }} {{ $a->id }}</code>. Sign in to the intended ChatGPT account using the device link, then reload Accounts.</p></details>
                @endif
                @include('usage')
                @if ($latest)
                    <p class="small">Latest run · <a href="/activity?job={{ $latest->id }}">Job #{{ $latest->id }}</a> · {{ ucfirst($latest->status) }}</p>
                @endif
                @if ($next)
                    <p class="small">Next approved warm-up · {{ \App\Support\Clock::show($next->next_at) }}</p>
                @endif
                @php($usageFailed=old('_form')==='usage-'.$a->id)
                <details @if($usageFailed) open @endif>
                    <summary>Record observed usage</summary>
                    <form method="post" class="stack" action="/accounts/{{ $a->id }}/usage">@csrf<input type="hidden" name="_form" value="usage-{{ $a->id }}"><div
                            class="fields"><label>Short window remaining (%)<input type="number" min="0"
                                    max="100" name="short_remaining" value="{{ $usageFailed?old('short_remaining'):'' }}"></label><label>Weekly remaining
                                (%)<input type="number" min="0" max="100"
                                    name="weekly_remaining" value="{{ $usageFailed?old('weekly_remaining'):'' }}"></label><label>Observed time, including UTC
                                offset<input name="observed_at" required
                                    value="{{ $usageFailed?old('observed_at'):now($u->timezone)->format('Y-m-d\TH:iP') }}"></label></div>
                        <button>Save manual entry</button></form>
                </details>
                @php($renameFailed=old('_form')==='rename-'.$a->id)
                <details @if($renameFailed) open @endif>
                    <summary>Edit account</summary>
                    <form class="actions" method="post" action="/accounts/{{ $a->id }}/rename">
                        @csrf<input type="hidden" name="_form" value="rename-{{ $a->id }}"><label>Nickname<input name="nickname" required
                                value="{{ $renameFailed?old('nickname'):$a->nickname }}"></label><label>Plan<input name="plan"
                                value="{{ $renameFailed?old('plan'):$a->plan }}"></label><button>Save changes</button></form>
                </details>
                <div class="actions">
                    <form method="post"
                        action="/accounts/{{ $a->id }}/{{ $a->paused ? 'resume' : 'pause' }}">
                        @csrf<button>{{ $a->paused ? 'Resume account' : 'Pause account and its schedules' }}</button>
                    </form>
                    <a class="button primary" href="/scheduler?account={{ $a->id }}">Plan warm-up</a>
                </div>
                <details>
                    <summary>Delete account and its history</summary>
                    <form class="actions" method="post" action="/accounts/{{ $a->id }}/delete">
                        @csrf<label>Current password<input name="current_password" type="password"
                                autocomplete="current-password" required></label><button>Delete account
                            permanently</button></form>
                </details>
            @endif
        </section>
    @endforeach @endsection
