@extends('layout')
@section('title', ['login' => 'Sign in', 'register' => 'Create account', 'recover' => 'Recover account',
    'verify' => 'Verify operator access'][$page])
@section('content')
    <section class="auth">
        <h1>@yield('title')</h1>
        <form method="post" class="stack" action="{{ $page === 'verify' ? '/operator/verify' : '/' . $page }}">@csrf
            @if($page==='verify' && request()->query('for')==='telegram')
                <input type="hidden" name="return_to" value="telegram">
            @endif
            @if ($page !== 'verify')
                <label>Username<input required name="username" autocomplete="username" maxlength="64"
                        value="{{ old('username') }}"></label>
            @endif
            @if ($page === 'register')
                <label>Display name (optional)<input name="display_name"
                        value="{{ old('display_name') }}"></label><label>Email (optional)<input type="email"
                        name="email" value="{{ old('email') }}"></label><label>Timezone<input required
                        name="timezone" data-browser-timezone value="{{ old('timezone') }}"
                        placeholder="Africa/Cairo"></label>
            @endif
            @if (in_array($page, ['recover', 'verify']))
                <label>{{ $page === 'recover' ? 'Recovery code' : 'Authenticator or MFA recovery code' }}<input required
                        name="code" autocomplete="one-time-code"></label>
            @endif
            @if ($page !== 'verify')
                <label>{{ $page === 'recover' ? 'New password' : 'Password' }}<input required name="password"
                        type="password" autocomplete="{{ $page === 'login' ? 'current-password' : 'new-password' }}"
                        @if ($page !== 'login') minlength="12" @endif></label>
            @endif
            @if (in_array($page, ['register', 'recover']))
                <label>Confirm password<input required name="password_confirmation" type="password"
                        autocomplete="new-password"></label>
            @endif
            <button class="primary">@yield('title')</button>
        </form>
        <div class="actions">
            @foreach (['login' => 'Sign in', 'register' => 'Create account', 'recover' => 'Recover account'] as $key => $text)
                @if ($key !== $page && $page !== 'verify')
                    <a href="/{{ $key }}">{{ $text }}</a>
                @endif
            @endforeach
        </div>
    </section>
@endsection
