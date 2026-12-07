@php($signinOnline = \Illuminate\Support\Facades\Cache::has('signin-worker-seen'))
@php($usageOnline = \Illuminate\Support\Facades\Cache::has('usage-worker-seen'))
@php($schedulerOnline = \App\Scheduling\Tick::healthy($state))
<div class="worker-strip">
    @foreach(['Scheduler'=>$schedulerOnline,'Sign-in'=>$signinOnline,'Usage'=>$usageOnline] as $label=>$online)
        <span><i class="{{ $online ? 'ok' : 'warn' }}"></i>{{ $label }} · {{ $online ? 'Online' : 'No heartbeat' }}</span>
    @endforeach
    @if(\App\Domains\Notifications\Telegram::webhookUrl())
        <a href="/telegram?tab=accounts">Telegram · {{ $personal && !$personal->enabled ? 'Paused' : ($binding?->confirmed_at ? 'Linked' : 'Set up') }}</a>
    @endif
</div>
@if(!$signinOnline || !$usageOnline)
    <p class="small warn">Waiting for {{ !$signinOnline && !$usageOnline ? 'sign-in and usage workers' : (!$signinOnline ? 'the sign-in worker' : 'the usage worker') }}. Pending requests will update when processing resumes.</p>
@endif
