<div class="line">
    <h3>Usage</h3>
    @if ($usage)
        <p class="meta">{{ match($usage->source) { 'codex'=>'Synced from Codex','demo'=>'Demo fixture',default=>'Entered manually' } }} ·
            {{ \App\Support\Clock::show($usage->observed_at) }}@if (\Illuminate\Support\Carbon::parse($usage->observed_at, 'UTC')->lt(now()->subDay()))
                · Older than 24 hours
            @endif
        </p>
        @foreach (['short_remaining' => 'Short window', 'weekly_remaining' => 'Weekly'] as $key => $label)
            @if ($usage->$key !== null)
                @php($prefix = explode('_',$key)[0])
                @php($duration = $usage->{$prefix.'_minutes'})
                @php($reset = $usage->{$prefix.'_reset'})
                <label>{{ $duration ? ($duration % 60 === 0 ? ($duration / 60).' h' : $duration.' min') : $label }} · {{ $usage->$key }}% remaining<progress
                    value="{{ $usage->$key }}" max="100"></progress></label>
                @if($reset)<p class="meta">Resets {{ \App\Support\Clock::show($reset) }}</p>@endif
            @else<p>
                    {{ $label }} · No entry</p>
            @endif
    @endforeach @else<p class="small">{{ $account->codex_profile ? 'Waiting for the first Codex usage sync.' : 'Connect ChatGPT for automatic usage updates.' }}</p>
    @endif
</div>
