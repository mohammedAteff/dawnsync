<?php

namespace App\Domains\Notifications;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\User;

final class Telegram
{
    public static function token(): ?string
    {
        if (!self::webhookUrl()) return null;
        $installation=DB::table('telegram_installation')->where('id',1)->firstOrFail(['token','transport']);
        if (!$installation->token) return config('dawn.token');
        return $installation->transport==='webhook' ? Crypt::decryptString($installation->token) : null;
    }

    public static function canManage(User $user,object $installation): bool
    {
        return $user->admin || $user->id===$installation->manager_id;
    }

    public static function webhookUrl(): ?string
    {
        $base=rtrim((string)config('app.url'),'/');
        $parts=parse_url($base);
        if (!filter_var($base,FILTER_VALIDATE_URL) || ($parts['scheme']??'')!=='https' ||
            isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) return null;
        $host=strtolower(rtrim(trim($parts['host']??'','[]'),'.'));
        if (filter_var($host,FILTER_VALIDATE_IP)) {
            if (!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)) return null;
        } elseif (!str_contains($host,'.') || str_ends_with($host,'.test') || str_ends_with($host,'.localhost') || str_ends_with($host,'.local')) {
            return null;
        }
        return $base.'/telegram/webhook';
    }

    public static function webhookSecret(#[\SensitiveParameter] ?string $token=null): ?string
    {
        $token??=self::token();
        if (!$token) return null;
        if ($explicit=config('dawn.webhook')) return $explicit;
        return $token && config('app.key') ? hash_hmac('sha256','dawnsync-webhook|'.$token,config('app.key')) : null;
    }

    public static function registrationConflict(string $url, #[\SensitiveParameter] string $token): ?string
    {
        [$ok,$info]=self::call('getWebhookInfo',[],$token);
        if (!$ok || !is_string($info['url']??null)) return 'Telegram could not verify the webhook. Try again.';
        if ($info['url']!=='' && $info['url']!==$url) return 'This bot already receives updates at another webhook. Use a dedicated bot or release that webhook first.';
        return null;
    }

    public static function personalSecret(#[\SensitiveParameter] string $token): string
    {
        return hash_hmac('sha256','personal-webhook|'.$token,config('app.key'));
    }

    public static function forBinding(object $binding): ?string
    {
        if (!self::webhookUrl()) return null;
        if (!$binding->bot_scope) return self::token();
        $token = DB::table('personal_bots')->where(['id'=>$binding->bot_scope,'user_id'=>$binding->user_id,'enabled'=>true])->value('token');
        return $token ? Crypt::decryptString($token) : null;
    }

    public static function ready(): bool
    {
        return (bool)self::token();
    }

    public static function call(string $method,array $data=[],#[\SensitiveParameter] ?string $token=null): array
    {
        try {
            $response=Http::asJson()->withoutRedirecting()->connectTimeout(3)->timeout(12)
                ->post('https://api.telegram.org/bot'.($token ?? self::token()).'/'.$method,$data);
            if ($response->successful() && $response->json('ok')===true) return [true,$response->json('result'),0];
            return [false,null,max(2,(int)$response->json('parameters.retry_after'))];
        } catch (\Throwable) {
            return [false,null,5];
        }
    }
}
