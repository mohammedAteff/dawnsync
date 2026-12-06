@extends('layout')
@section('title','Preview warm-up plan')
@section('content')
<h1>Preview warm-up plan</h1>
<section><h2>{{ $accounts->count() }} {{ Str::plural('account',$accounts->count()) }} · {{ $rule['recurrence']==='once'?'One night':'Every day' }}</h2>
<p>{{ $rule['operation']==='codex'?'Send a real Codex request for a morning briefing on each linked subscription. This uses subscription allowance.':'Post a warm-up notification to your dashboard and linked Telegram chat.' }}</p>
@foreach($accounts as $account)
<div class="line"><strong>{{ $account->nickname }}</strong>
@if($rule['operation']==='codex' && $account->codex_profile)<p class="meta">Reviewed enrollment · {{ substr(hash('sha256',$account->codex_profile),0,10) }}</p>@endif
<p>Planned warm-up · {{ \App\Support\Clock::show($occurrence['at'],$rule['timezone']) }}<br>Wake-up · {{ \App\Support\Clock::show($occurrence['wake'],$rule['timezone']) }}</p>
@foreach($conflicts[$account->id] as $match)
<p>Schedule #{{ $match['id'] }} · {{ \App\Support\Clock::show($match['at'],$rule['timezone']) }} · {{ $match['identical']?'This identical plan will be reused.':'Both schedules will share one warm-up at this time.' }}</p>
@endforeach
<p>Estimated time remaining at wake-up · <strong>{{ $rule['remaining_minutes'] }} min</strong></p></div>
@endforeach
<p class="small">Your {{ $rule['window_minutes'] }}-minute estimate assumes a window starts at the planned warm-up. Provider timing can differ. Cron checks every {{ config('dawn.precision') }} min. Requests may finish at different times.</p>
@if($rule['operation']==='codex')<p class="small">When schedules for the same enrollment meet at a later UTC instant, they share one scheduled warm-up. Each schedule keeps its own history.</p>@endif
@php($missing=$rule['operation']==='codex' && $accounts->contains(fn($a)=>!$a->codex_profile))
@if($missing)<p class="warn">Connect these subscriptions in Accounts before approval: {{ $accounts->whereNull('codex_profile')->pluck('nickname')->join(', ') }}.</p><a href="/accounts">Manage accounts</a>@endif
<form class="actions" method="post" action="/scheduler/window/approve">@csrf<input type="hidden" name="ticket" value="{{ $ticket }}"><button class="primary" @disabled($missing)>Approve this plan</button><button name="edit" value="1">Edit plan</button><a href="/scheduler">Cancel</a></form>
</section>@endsection
