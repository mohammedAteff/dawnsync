<!doctype html>
<html lang="en" dir="ltr" data-theme="{{ auth()->user()?->preferences['theme'] ?? 'system' }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body><a class="skip" href="#main">Skip to content</a>
    <header>
        <div class="bar"><a class="brand" href="{{ url('/') }}"><span class="sun"
                    aria-hidden="true">☀</span>{{ config('app.name') }}</a>
            @auth<div class="tools">
                    <form method="post" action="/settings/theme">@csrf<label class="inline">Theme <select
                                aria-label="Theme" name="theme" onchange="this.form.requestSubmit()">
                                @foreach (['system', 'light', 'dark'] as $mode)
                                    <option @selected((auth()->user()->preferences['theme'] ?? 'system') === $mode) value="{{ $mode }}">
                                        {{ ucfirst($mode) }}</option>
                                @endforeach
                            </select>
                        </label><noscript><button>Apply</button></noscript></form>
            </div>@endauth
        </div>
        @auth<nav aria-label="Primary">
                <div class="bar nav">
                    @foreach (['Dashboard' => '/', 'Accounts' => '/accounts', 'Scheduler' => '/scheduler', 'Activity' => '/activity', ...(\App\Domains\Notifications\Telegram::webhookUrl() ? ['Telegram'=>'/telegram'] : []), 'Settings' => '/settings'] as $label => $path)
                        <a href="{{ $path }}"
                            @if (request()->getPathInfo() === $path) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </div>
        </nav>@endauth
    </header>
    <main id="main">
        @if (session('status'))
            <p class="notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="notice error" role="alert"><strong>Review these fields</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                @if($errors->has('accounts'))<div class="actions"><a class="button primary" href="/accounts">Review accounts</a></div>@endif
            </div>
        @endif
        @yield('content')
    </main>
    @auth<footer>
            <a class="button primary" href="/help">Help & privacy</a>
            @if (auth()->user()->admin)
                <a class="button primary" href="/admin">Administration</a>
            @endif
            <form action="/logout" method="post">@csrf<button class="primary">Sign out</button></form>
    </footer>@endauth
</body>

</html>
