<div class="line">
    <h3>Usage</h3>
    @if ($usage)
        <p class="meta">{{ $usage->source === 'demo' ? 'Demo fixture' : 'Entered manually' }} ·
            {{ \App\Support\Clock::show($usage->observed_at) }}@if (\Illuminate\Support\Carbon::parse($usage->observed_at, 'UTC')->lt(now()->subDay()))
                · Older than 24 hours
            @endif
        </p>
        @foreach (['short_remaining' => 'Short window', 'weekly_remaining' => 'Weekly'] as $key => $label)
            @if ($usage->$key !== null)
                <label>{{ $label }} · {{ $usage->$key }}% remaining<progress
                    value="{{ $usage->$key }}" max="100"></progress></label>@else<p>
                    {{ $label }} · No entry</p>
            @endif
    @endforeach @else<p class="small">No manual usage entry. Automatic usage and
            reset times are unavailable.</p>
    @endif
</div>
