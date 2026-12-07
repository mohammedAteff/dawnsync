@unless($a->codex_profile)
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
@endunless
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
</div>
@if($a->codex_profile)
    <details><summary>Disconnect subscription</summary>
        <form class="stack" method="post" action="/accounts/{{ $a->id }}/disconnect">@csrf
            <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
            <button>Disconnect and pause Codex plans</button>
        </form>
    </details>
@endif
<details>
    <summary>Delete account and its history</summary>
    <form class="actions" method="post" action="/accounts/{{ $a->id }}/delete">
        @csrf<label>Current password<input name="current_password" type="password"
                autocomplete="current-password" required></label><button>Delete account
            permanently</button></form>
</details>
