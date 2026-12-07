<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
return Application::configure(basePath: dirname(__DIR__))
    ->withCommands([App\Console\ConnectSubscription::class])
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->validateCsrfTokens(except: ['telegram/webhook','telegram/webhook/*']);
        $middleware->alias(['current' => App\Http\CurrentSession::class, 'operator' => App\Http\Operator::class]);
    })->withExceptions(function ($exceptions) {
        $exceptions->dontFlash(['password','password_confirmation','current_password','code','secret','bot_token']);
    })->create();
