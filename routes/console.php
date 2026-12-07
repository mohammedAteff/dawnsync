<?php
use App\Models\User;
use App\Identity\Codes;
use App\Scheduling\Tick;
use Illuminate\Support\Facades\{Artisan,DB,Schedule};
use PragmaRX\Google2FA\Google2FA;
Artisan::command('dawn:signin',function (App\Provider\SubscriptionSync $sync) {
    if (function_exists('proc_open')) {
        \Illuminate\Support\Facades\Cache::put('signin-worker-seen',now()->timestamp,now()->addMinutes(4));
    }
    $sync->signIn();
});
Artisan::command('dawn:usage',function (App\Provider\SubscriptionSync $sync) {
    if (function_exists('proc_open')) {
        \Illuminate\Support\Facades\Cache::put('usage-worker-seen',now()->timestamp,now()->addMinutes(4));
    }
    $sync->refresh();
});
Artisan::command('dawn:tick',function (Tick $tick) {
    $tick->cycle();
    $this->info('Tick completed at '.now()->toIso8601String());
});
Schedule::call(fn()=>app(Tick::class)->cycle())->name('DawnSync tick')->everyMinute();
Artisan::command('dawn:prune',function () { Tick::prune(); });

Artisan::command('dawn:webhook {--install : Register the configured HTTPS destination}', function () {
    $token = \App\Domains\Notifications\Telegram::token();
    $secret = \App\Domains\Notifications\Telegram::webhookSecret();
    $url = \App\Domains\Notifications\Telegram::webhookUrl();
    if (!$token || !is_string($secret) || !preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $secret) ||
        !$url) {
        $this->error('Configure an HTTPS app URL, bot token and valid webhook secret.');
        return 1;
    }
    if (!$this->option('install')) {
        $this->info('Local configuration complete. Use --install to register this deployment with Telegram.');
        return 0;
    }
    if ($error=\App\Domains\Notifications\Telegram::registrationConflict($url,$token)) {
        $this->error($error);
        return 1;
    }
    try {
        $reply = \Illuminate\Support\Facades\Http::asJson()->withoutRedirecting()->timeout(6)
            ->post('https://api.telegram.org/bot'.$token.'/setWebhook', [
                'url'=>$url, 'secret_token'=>$secret, 'allowed_updates'=>['message','callback_query'],
            ]);
        if ($reply->successful() && $reply->json('ok') === true && $reply->json('result') === true) {
            $this->info('Telegram accepted the webhook configuration. Complete a private chat delivery test.');
            return 0;
        }
    } catch (Throwable) {
        // The exception can contain a credential-bearing URL.
    }
    $this->error('Webhook registration could not be confirmed. Check configuration and outbound HTTPS.');
    return 1;
});
Artisan::command('dawn:owner {username}',function () {
    $name=$this->argument('username');
    if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$name) || User::where('username',$name)->exists() || User::where('admin',true)->exists()) { $this->error('Choose an unused username for the first operator.'); return 1; }
    $pass=$this->secret('New operator password (12–72 bytes)');
    if (!is_string($pass) || strlen($pass)<12 || strlen($pass)>72 || $pass!==$this->secret('Confirm password')) return 1;
    $secret=(new Google2FA)->generateSecretKey(32);
    [$codes,$mfa]=DB::transaction(function () use ($name,$pass,$secret) {
        DB::table('service_state')->lockForUpdate()->first();
        abort_if(User::where('admin',true)->exists(),409);
        $u=new User(['username'=>$name,'password'=>$pass,'timezone'=>'UTC']); $u->admin=true; $u->totp_secret=$secret; $u->save();
        return [Codes::issue($u,'password'),Codes::issue($u,'mfa')];
    });
    $this->info('Enroll this TOTP secret in your authenticator: '.$secret);
    $this->line('Password recovery: '.implode(' ',$codes)); $this->line('MFA recovery: '.implode(' ',$mfa));
});
Artisan::command('dawn:preflight',function () {
    $checks=['PHP 8.3+'=>PHP_VERSION_ID>=80300,'app key'=>(bool)config('app.key'),'debug disabled'=>!config('app.debug'),
        'writable cache'=>is_writable(base_path('bootstrap/cache')),'writable storage'=>is_writable(storage_path('framework/views')),
        'assets'=>is_file(public_path('build/manifest.json'))];
    foreach (['curl','pdo_mysql','mbstring','openssl','fileinfo','dom','ctype','session','tokenizer','xml','filter','hash','pcre'] as $ext) $checks['PHP '.$ext]=extension_loaded($ext);
    try { $db=DB::connection(); $checks['schema']=\Illuminate\Support\Facades\Schema::hasColumn('service_state','tick_token') && $db->table('service_state')->where('id',1)->exists(); $checks['MySQL-compatible engine']=$db->getDriverName()==='mysql'; }
    catch (Throwable) { $checks['schema']=false; }
    if (app()->isProduction()) {
        $checks['secure session cookie']=(bool)config('session.secure');
        $checks['HTTPS application URL']=str_starts_with(config('app.url'),'https://');
    }
    foreach ($checks as $label=>$ok) $this->line(($ok?'PASS ':'CHECK ').$label);
    $state=($checks['schema']??false)?DB::table('service_state')->first():null;
    $checks['recent completed cron tick']=$state && Tick::healthy($state);
    $this->line(($checks['recent completed cron tick']?'PASS ':'CHECK ').'recent completed cron tick');
    $binary=app(\App\Provider\CodexClient::class)->binary();
    $this->line((function_exists('proc_open') && $binary && is_executable($binary)?'AVAILABLE ':'CHECK ').
        'optional native Codex execution (CLI executable and proc_open)');
    $this->line('Verify two advancing completed ticks and one actual signed-out due post using the deployed cron entry.');
    return in_array(false,$checks,true)?1:0;
});
