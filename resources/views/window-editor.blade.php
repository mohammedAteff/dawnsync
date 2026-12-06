@php($estimate=$schedule ? json_decode($schedule->rule,true) : [])
<section id="window-plan"><h2>{{ $schedule?'Edit estimated-window plan':'Plan around wake-up' }}</h2>
<form class="stack" method="post" action="/scheduler/window/preview">@csrf
<input type="hidden" name="version" value="{{ $schedule?->version??0 }}">
@if($schedule)<input type="hidden" name="schedule_id" value="{{ $schedule->id }}">@endif
<fieldset><legend>Accounts sharing this warm-up time</legend><div class="actions">
@foreach($accounts as $item)<label class="inline"><input type="checkbox" name="accounts[]" value="{{ $item->id }}" @checked(in_array($item->id,old('accounts',[$schedule?->account_id??$account?->id])))>{{ $item->nickname }}</label>@endforeach
</div></fieldset>
<div class="fields">
<label>Action<select name="operation"><option value="codex" @selected(old('operation',$estimate['operation']??'codex')==='codex')>Send Codex warm-up</option><option value="notification" @selected(old('operation',$estimate['operation']??'codex')==='notification')>Notify me only</option></select></label>
<label>Wake-up time<input required type="time" name="wake" value="{{ old('wake',$estimate['wake']??$u->preferences['wake']??'08:00') }}"></label>
<label>Timezone<input required name="timezone" value="{{ old('timezone',$estimate['timezone']??$u->timezone) }}"></label>
<label>Estimated window (minutes)<input required type="number" min="1" max="1440" name="window_minutes" placeholder="e.g. 300" value="{{ old('window_minutes',$estimate['window_minutes']??$u->preferences['window_minutes']??'') }}"></label>
<label>Time remaining at wake-up (minutes)<input required type="number" min="0" max="1440" name="remaining_minutes" value="{{ old('remaining_minutes',$estimate['remaining_minutes']??$u->preferences['remaining_minutes']??60) }}"></label>
</div>
<div class="fields" x-data="{ repeat: @js(old('recurrence',$estimate['recurrence']??'daily')) }"><label>Repeat<select name="recurrence" x-model="repeat"><option value="daily">Every day</option><option value="once">One night</option></select></label>
<label x-show="repeat==='once'">Wake-up date<input type="date" name="date" value="{{ old('date',$estimate['date']??'') }}"></label></div>
<button class="primary">Preview warm-up times</button></form></section>
