<?php

namespace App\Http;

use App\Domains\Notifications\Telegram;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TelegramSetup
{
    public function connect(Request $request)
    {
        $user=$request->user();
        $installation=DB::table('telegram_installation')->firstOrFail();
        abort_unless(Telegram::canManage($user,$installation),403);
        if ($user->admin && $request->session()->get('mfa_until',0)<=time()) return redirect('/operator/verify?for=telegram');
        $data=$request->validate(['bot_token'=>['required','string','max:128','regex:/^[1-9]\d{0,18}:[A-Za-z0-9_-]{20,100}$/D']]);
        $lock=Cache::lock('telegram-installation-setup',90);
        if (!$lock->get()) return back()->withErrors(['bot_token'=>'Bot setup is already in progress. Try again shortly.']);
        try {
            $this->configure($user,$data['bot_token']);
        } finally {
            $lock->release();
        }
        if (!DB::table('telegram_bindings')->where('user_id',$user->id)->exists()) {
            return app(Workspace::class)->link($request,'start');
        }
        return redirect('/settings#telegram')->with('status','Bot connected. Link your private chat below to open the Telegram menu.');
    }

    public function linkStatus(Request $request)
    {
        $binding=DB::table('telegram_bindings')->where('user_id',$request->user()->id)->first();
        $state=match (true) {
            !$binding=>'expired',
            (bool)$binding->confirmed_at=>'linked',
            $binding->expires_at<=now()->toDateTimeString()=>'expired',
            (bool)$binding->sender=>'confirm',
            default=>'waiting',
        };
        return response()->json(['state'=>$state]);
    }

    public function linkPage(Request $request)
    {
        $code=$request->session()->pull('telegram_link_code');
        if (!$code || !DB::table('telegram_bindings')->where(['user_id'=>$request->user()->id,'code_hash'=>hash('sha256',$code)])
            ->where('expires_at','>',now())->exists()) return redirect('/settings#telegram');
        return response()->view('link',compact('code'))->header('Referrer-Policy','no-referrer');
    }

    private function configure(User $user, #[\SensitiveParameter] string $token): void
    {
        $url=Telegram::webhookUrl();
        if (!$url) $this->invalid('Connect your bot from the hosted HTTPS website.');
        [$ok,$me]=Telegram::call('getMe',[],$token);
        if (!$ok || ($me['is_bot']??false)!==true || !is_int($me['id']??null) ||
            (string)$me['id']!==explode(':',$token,2)[0] || !preg_match('/^[A-Za-z0-9_]{5,32}$/D',$me['username']??'')) {
            $this->invalid('Telegram could not verify this bot. Check the BotFather token and try again.');
        }
        $previous=DB::table('telegram_installation')->firstOrFail();
        $legacy=config('dawn.token');
        $pin=storage_path('app/private/telegram-local.id');
        $oldId=$previous->bot_id ?? ($legacy ? explode(':',$legacy,2)[0] : (is_file($pin)?trim(file_get_contents($pin)):null));
        if ($oldId && (string)$oldId!==(string)$me['id']) {
            $this->invalid('This installation is already paired to another bot. Enter a token for the same bot to preserve its chat bindings.');
        }
        if (!$oldId && DB::table('telegram_bindings')->whereNotNull('sender')->exists()) {
            $this->invalid('Existing chat links have no verified bot identity. Unlink those chats before connecting a new bot.');
        }
        if (DB::table('personal_bots')->where('bot_id',$me['id'])->exists()) $this->invalid('Choose a dedicated bot.');
        if ($error=Telegram::registrationConflict($url,$token)) $this->invalid($error);

        [$accepted,$result]=Telegram::call('setWebhook',['url'=>$url,'secret_token'=>Telegram::webhookSecret($token),
            'allowed_updates'=>['message','callback_query']],$token);
        if (!$accepted || $result!==true) $this->invalid('Telegram did not confirm webhook registration. Check the public HTTPS address and reconnect.');
        DB::transaction(function () use ($user,$me,$token) {
            $row=DB::table('telegram_installation')->lockForUpdate()->firstOrFail();
            $owner=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless(!$owner->suspended && Telegram::canManage($owner,$row),403);
            abort_if($row->bot_id && (string)$row->bot_id!==(string)$me['id'],409);
            DB::table('telegram_installation')->where('id',1)->update(['bot_id'=>$me['id'],'username'=>$me['username'],
                'token'=>Crypt::encryptString($token),'transport'=>'webhook']);
            DB::table('audit')->insert(['actor'=>$owner->id,'event'=>'telegram bot configured','at'=>now()]);
        },3);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['bot_token'=>$message]);
    }
}
