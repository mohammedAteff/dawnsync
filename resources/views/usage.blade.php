<div class="line" @if($account->codex_profile && !$account->paused) data-usage-account="{{ $account->id }}" @endif>
    <h3>Usage</h3>
    @if ($account->codex_profile && !$account->paused)
        @if ($account->sync_issue === 'sign-in required')
            @unless(isset($card))<p class="warn">Reconnect ChatGPT in Accounts.</p>@endunless
        @elseif ($account->sync_issue)
            <p class="warn">Usage is delayed. DawnSync will keep checking automatically.</p>
        @elseif ($account->usage_status === 'retrying')
            <p class="meta">Waiting for the next automatic usage check.</p>
        @endif
    @endif
    @if ($usage)
        <p class="meta">{{ match($usage->source) { 'codex'=>'Synced from Codex','demo'=>'Demo fixture',default=>'Entered manually' } }} ·
            {{ \App\Support\Clock::show($usage->observed_at) }}@if (\Illuminate\Support\Carbon::parse($usage->observed_at, 'UTC')->lt(now()->subDay()))
                · Older than 24 hours
            @endif
        </p>
        @if($usage->credits !== null)<p>Credits · {{ $usage->credits }}</p>@endif
        @foreach (['short_remaining' => 'Short window', 'weekly_remaining' => 'Weekly'] as $key => $label)
            @if ($usage->$key !== null)
                @php($prefix = explode('_',$key)[0])
                @php($duration = $usage->{$prefix.'_minutes'})
                @php($reset = $usage->{$prefix.'_reset'})
                <label>{{ match (true) { !$duration => $label, $duration == 10080 => 'Weekly', $duration % 60 === 0 => ($duration / 60).' h', default => $duration.' min' } }} · {{ $usage->$key }}% remaining<progress
                    value="{{ $usage->$key }}" max="100"></progress></label>
                @if($reset)<p class="meta"><span data-reset="{{ \Illuminate\Support\Carbon::parse($reset,'UTC')->timestamp }}"></span>Reset time · {{ \App\Support\Clock::show($reset) }}</p>@endif
            @else<p>
                    {{ $label }} · No entry</p>
            @endif
    @endforeach @else<p class="small">{{ $account->codex_profile ? 'Waiting for the first Codex usage sync.' : 'Connect ChatGPT for automatic usage updates.' }}</p>
    @endif
</div>
