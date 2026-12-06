@extends('layout')
@section('title', 'Recovery codes')
@section('content')<section>
        <h1>Save your recovery codes</h1>
        <p>Keep these in a private place. Each code can reset your password once. This is the only time they are
            displayed.</p>
        <ul>
            @foreach ($codes as $code)
                <li><code>{{ $code }}</code></li>
            @endforeach
        </ul>
        <div class="actions"><a class="button primary" href="/">I saved my codes</a></div>
</section>@endsection
