@extends('layout')
@section('title', 'Link Telegram')
@section('content')<section>
        <h1>Link your private Telegram chat</h1>
        <p>Send this command to the installation’s bot in a private chat within ten minutes.</p>
        <p><code>/start {{ $code }}</code></p>
        @if($name=\Illuminate\Support\Facades\DB::table('telegram_installation')->value('username'))
            <p><a class="button primary" href="https://t.me/{{ $name }}?start={{ $code }}" target="_blank" rel="noopener noreferrer">Open {{ '@'.$name }} in Telegram</a></p>
        @endif
        <p data-telegram-link-wait role="status">Waiting for you to press Start in Telegram…</p>
        <div class="actions"><a class="button primary" href="/settings#telegram">Return to Settings to confirm the chat</a></div>
</section>@endsection
