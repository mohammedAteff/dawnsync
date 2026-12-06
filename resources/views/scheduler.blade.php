@extends('layout')
@section('title', 'Scheduler')
@section('content')<h1>
        Scheduler</h1>
    @php($editingWindow = $schedule && isset(json_decode($schedule->rule,true)['window_minutes']))
    @if ($accounts->isNotEmpty() && (!$schedule || $editingWindow)) @include('window-editor') @endif
    @if ($accounts->isEmpty())
        <section>
            <h2>Plan your first warm-up</h2><a href="/accounts">Add a manual account to begin</a>
        </section>
    @elseif (!$editingWindow)
        @php($r = $schedule ? json_decode($schedule->rule, true) : [])
        <section id="editor">
            <h2>{{ $schedule ? 'Edit schedule #' . $schedule->id : 'Schedule a fixed-time warm-up' }}</h2>
            <p class="small">Choose the action and set the warm-up time yourself.
            </p>
            <form class="stack" method="post" action="/scheduler" x-data="{ recurrence: @js(old('recurrence', $r['recurrence'] ?? 'daily')) }">@csrf
                <input type="hidden" name="version" value="{{ $schedule?->version ?? 0 }}">
                @if ($schedule)
                    <input type="hidden" name="schedule_id" value="{{ $schedule->id }}">
                @endif
                <div class="fields"><label>Account<select required name="account_id">
                            @foreach ($accounts as $a)
                                <option value="{{ $a->id }}" @selected($a->id == (int) old('account_id', $schedule?->account_id ?? $account?->id))>
                                    {{ $a->nickname }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Action<select name="operation">
                        <option value="notification" @selected(old('operation',$r['operation']??'notification')==='notification')>Notify me only</option>
                        <option value="codex" @selected(old('operation',$r['operation']??'notification')==='codex')>Send Codex warm-up</option>
                    </select></label>
                    <label>Repeat<select name="recurrence" x-model="recurrence">
                            @foreach (['daily' => 'Every day', 'once' => 'One night', 'selected' => 'Selected wake-up days', 'split' => 'Different working and weekend times'] as $key => $name)
                                <option value="{{ $key }}" @selected(old('recurrence', $r['recurrence'] ?? 'daily') === $key)>
                                    {{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Timezone<input name="timezone" required
                            value="{{ old('timezone', $r['timezone'] ?? $u->timezone) }}"></label>
                </div>
                <div class="fields">
                    @foreach (['time' => 'Warm-up time', 'wake' => 'Wake-up time'] as $key => $label)
                        <label>{{ $label }}<input type="time" required name="{{ $key }}"
                                value="{{ old($key, $r[$key] ?? ($u->preferences[$key] ?? ($key === 'time' ? '04:00' : '08:00'))) }}"></label>
                    @endforeach
                </div>
                <label x-show="recurrence==='once'">Wake-up date<input type="date" name="date"
                        value="{{ old('date', $r['date'] ?? '') }}"></label>
                <fieldset x-show="['selected','split'].includes(recurrence)">
                    <legend>Selected working or wake-up days</legend>
                    <div class="actions">
                        @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $num => $day)
                            <label class="inline"><input type="checkbox" name="days[]"
                                    value="{{ $num }}"
                                    @checked(in_array($num, old('days', $r['days'] ?? [1, 2, 3, 4, 5])))>{{ $day }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="fields" x-show="recurrence==='split'">
                    @foreach (['weekend_time' => 'Other days · warm-up', 'weekend_wake' => 'Other days · wake-up'] as $key => $label)
                        <label>{{ $label }}<input type="time" name="{{ $key }}"
                                value="{{ old($key, $r[$key] ?? ($key === 'weekend_time' ? '05:00' : '09:00')) }}"></label>
                    @endforeach
                </div>
                <details>
                    <summary>Timing details</summary>
                    <p>Times follow your schedule timezone. A warm-up later than wake-up falls on the previous
                        date. Missing daylight-saving times are skipped. A repeated time runs at its first
                        occurrence. Hosting precision is configured at {{ config('dawn.precision') }} minutes.
                    </p>
                </details>
                <button class="primary">Save draft and preview</button>
            </form>
        </section>
    @endif
    @foreach ($schedules as $s)
        @php($rule = json_decode($s->rule, true))
        <section id="preview-{{ $s->id }}">
            <div class="row">
                <h2>{{ $s->nickname }} · warm-up #{{ $s->id }}</h2><strong
                    class="badge">{{ ucfirst($s->status) }}</strong>
            </div>
            <p>{{ ['once' => 'One night', 'daily' => 'Every day', 'split' => 'Working and weekend times', 'selected' => 'Selected days'][$rule['recurrence']] }}
                · {{ $rule['timezone'] }} · Version {{ $s->version }}</p>
            <p>{{ ($rule['operation'] ?? '') === 'codex' ? 'Codex subscription request' : 'Warm-up notification' }}
                @isset($rule['remaining_minutes']) · {{ $rule['remaining_minutes'] }} min estimated remaining at wake-up @endisset</p>
            @if (in_array($rule['recurrence'], ['selected', 'split']))
                <p>Selected days ·
                    {{ collect($rule['days'])->map(fn($d) => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$d - 1])->implode(', ') }}
                    @if ($rule['recurrence'] === 'split')
                        · Other days {{ $rule['weekend_time'] }} / wake {{ $rule['weekend_wake'] }}
                    @endif
                </p>
            @endif
            @if ($s->enrollment)<p class="meta">Reviewed enrollment · {{ substr(hash('sha256',$s->enrollment),0,10) }}</p>@endif
            @if ($s->next_at)
                @php($o = \App\Scheduling\Calendar::next($rule, new DateTimeImmutable($s->next_at . ' UTC -1 second')))
                <p>Warm-up ·
                    <strong>{{ \App\Support\Clock::show($s->next_at, $rule['timezone']) }}</strong><br>Wake-up ·
                    {{ \App\Support\Clock::show($o['wake'] ?? null, $rule['timezone']) }}</p>
            @endif
            @if ($s->status === 'pending approval')
                @if ($s->account_paused)<p>Resume <a href="/accounts?account={{ $s->account_id }}">{{ $s->nickname }}</a> before approving.</p>@endif
                @unless(\App\Scheduling\Tick::healthy($state))<p>Check the hosting cron entry before relying on this schedule. Last completed tick · {{ \App\Support\Clock::show($state->heartbeat) }}.</p>@endunless
                @foreach(\App\Scheduling\Planner::conflicts($u->id,$s->account_id,$s->enrollment,$rule,$s->id) as $match)
                    <p>Schedule #{{ $match['id'] }} · {{ \App\Support\Clock::show($match['at'],$rule['timezone']) }} · {{ $match['identical']?'This identical plan will be reused.':'Both schedules will share one warm-up at this time.' }}</p>
                @endforeach
                <p class="small">{{ ($rule['operation']??'')==='codex' ? 'Uses this account’s Codex subscription' : 'Dashboard notification' }} · Usage entered manually · Cron precision
                    {{ config('dawn.precision') }} min. This version requires approval.</p>
            @endif
            @if (($rule['operation']??'')==='codex' && (!$s->enrollment || $s->codex_profile!==$s->enrollment))
                <p>Subscription needs fresh review. <a href="/accounts?account={{ $s->account_id }}">Review account</a>, then edit this schedule.</p>
            @endif
            <div class="actions">
                @if ($s->status === 'pending approval' && !$s->account_paused && (($rule['operation']??'')!=='codex' || ($s->enrollment && $s->codex_profile===$s->enrollment)))
                    @include('schedule-action', [
                        'action' => 'approve',
                        'label' => 'Approve and save',
                    ])
                @endif
                @if ($s->status === 'active')
                    @include('schedule-action', ['action' => 'pause', 'label' => 'Pause']) @include('schedule-action', [
                        'action' => 'run',
                        'label' => ($rule['operation'] ?? '') === 'codex' ? 'Queue warm-up now' : 'Post notification now',
                    ])
                @endif
                @if ($s->status === 'paused' && !$s->account_paused)
                    @include('schedule-action', [
                        'action' => 'resume',
                        'label' => 'Resume approved version',
                    ])
                @endif
                @if (!in_array($s->status, ['cancelled', 'finished']))
                    <a href="/scheduler?edit={{ $s->id }}#editor">Edit
                        schedule</a>@include('schedule-action', [
                            'action' => 'cancel',
                            'label' => 'Cancel schedule',
                        ])
                @endif
            </div>
        </section>
    @endforeach
    @if($schedulePages->hasPages())
        <nav class="actions" aria-label="Schedule pages">
            @if($url=$schedulePages->previousPageUrl())<a href="{{ $url }}">Previous schedules</a>@endif
            @if($url=$schedulePages->nextPageUrl())<a href="{{ $url }}">More schedules</a>@endif
        </nav>
    @endif
@endsection
