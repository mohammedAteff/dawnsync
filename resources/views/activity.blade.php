@extends('layout')
@section('title', $receipt ? 'Job #'.$history->first()->id : 'Activity')
@section('content')
    <h1>@yield('title')</h1>
    @if ($receipt)
        <p><a href="/activity">All activity</a></p>
    @else
        <section>
            <form class="inline" method="get" action="/activity">
                <label>Status
                    <select name="status">
                        <option value="">All results</option>
                        @foreach (['queued','running','authorization required','pending','completed','failed','missed','skipped','blocked','uncertain'] as $status)
                            <option value="{{ $status }}" @selected($filter === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <button>Filter</button>
            </form>
        </section>
    @endif
    <section data-live="activity" aria-live="polite" @if($history->getCollection()->whereIn('status',['queued','running'])->isNotEmpty()) data-pending @endif>
        <h2>{{ $receipt ? $history->first()->nickname : 'Run history' }}</h2>
        @forelse($history as $j)
            <div @class(['line'=>!$receipt])>
                @unless($receipt)<strong><a href="/activity?job={{ $j->id }}">Job #{{ $j->id }}</a> · {{ $j->nickname }}</strong>@endunless
                <p>{{ $j->operation === 'codex' ? (str_starts_with($j->occurrence,'reset/') ? 'Reset warm-up' : 'Codex warm-up') : 'Dashboard notification' }} · {{ ucfirst($j->status) }}</p>
                <p>{{ $j->result }}</p>
                <p class="meta">{{ str_contains($j->occurrence,'manual/') || str_starts_with($j->occurrence,'codex/') ? 'Requested' : 'Planned' }} · {{ \App\Support\Clock::show($j->scheduled_at) }}
                    @if($j->started_at && $j->attempts && $j->status!=='missed')<br>Worker started · {{ \App\Support\Clock::show($j->started_at) }}@endif
                    @if($j->cli_started_at)<br>Local Codex CLI started · {{ \App\Support\Clock::show($j->cli_started_at) }}@endif
                    @if($j->finished_at)<br>Finished · {{ \App\Support\Clock::show($j->finished_at) }}@endif
                    <br>Telegram · {{ ucfirst($j->telegram_status ?? 'No delivery recorded') }}</p>
                @if($j->status==='queued')
                    <p class="meta">Waiting for the scheduler. This page updates automatically.</p>
                @endif
                @if(in_array($j->status,['uncertain','blocked'],true))
                    <p><a href="/accounts?account={{ $j->account_id }}">Review this account</a> and its activity before starting a fresh warm-up.</p>
                @endif
                @if ($j->brief)<p>{{ $j->brief }}</p>@endif
                @if ($j->status === 'authorization required')<a href="/accounts?account={{ $j->account_id }}">Manage subscription</a>@endif
                @if ($j->status === 'missed')
                    <a href="/scheduler">Review next warm-up</a>
                @endif
            </div>
        @empty<p>No matching runs.</p>
        @endforelse
        @if ($history->hasPages())
            <nav class="actions" aria-label="Activity pages">
                @if ($history->previousPageUrl())
                    <a href="{{ $history->previousPageUrl() }}">Previous</a>
                @endif
                @if ($history->nextPageUrl())
                    <a href="{{ $history->nextPageUrl() }}">Next</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
