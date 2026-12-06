<form action="/scheduler/{{ $s->id }}/{{ $action }}" method="post">
    @csrf<input type="hidden" name="version" value="{{ $s->version }}">
    @if ($action === 'approve')
        <input type="hidden" name="preview" value="{{ $s->next_at }}">
    @elseif($action === 'run')
        <input type="hidden" name="intent" value="{{ \Illuminate\Support\Str::uuid() }}">
    @endif
    <button @class(['primary' => $action === 'approve'])>{{ $label }}</button>
</form>
