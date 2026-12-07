@extends('layout')
@section('title', 'Link Telegram')
@section('content')<section>
        <h1>Link your private Telegram chat</h1>
        <p>Send this command to your bot in a private chat within ten minutes.</p>
        <p><code>/start {{ $code }}</code></p>
        @php($personalName = \Illuminate\Support\Facades\DB::table('personal_bots')->where('user_id',auth()->id())->value('username'))
        @php($returnTo = $personalName ? '/telegram?tab=accounts' : '/settings#telegram')
        @if($name=$personalName ?? \Illuminate\Support\Facades\DB::table('telegram_installation')->value('username'))
            <p><a class="button primary" href="https://t.me/{{ $name }}?start={{ $code }}" target="_blank" rel="noopener noreferrer">Open {{ '@'.$name }} in Telegram</a></p>
        @endif
        <p data-telegram-link-wait data-return-to="{{ $returnTo }}" role="status">Waiting for you to press Start in Telegram…</p>
        <div class="actions"><a class="button primary" href="{{ $returnTo }}">Confirm chat in DawnSync</a></div>
</section>@endsection
