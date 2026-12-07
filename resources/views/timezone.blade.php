<label>Timezone
    <select name="timezone" required @if($detect ?? false) data-browser-timezone @endif>
        <option value="">Choose a city or timezone</option>
        @foreach(\App\Support\Clock::zones() as $zoneId => $zoneLabel)
            <option value="{{ $zoneId }}" @selected($selectedZone === $zoneId)>{{ $zoneLabel }}</option>
        @endforeach
    </select>
</label>
