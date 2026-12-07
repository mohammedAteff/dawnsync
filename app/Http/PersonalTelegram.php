<?php

namespace App\Http;

use App\Domains\Notifications\{Bot, Outbox, Telegram};
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Crypt, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PersonalTelegram
{
    public function page(Request $request)
    {
        $user = $request->user();
        $tabs = ['overview'=>'Overview','accounts'=>'Bot & accounts','commands'=>'Commands','history'=>'Delivery history'];
        $tab = $request->query('tab','overview');
        abort_unless(is_string($tab) && isset($tabs[$tab]),404);
        $bot = DB::table('personal_bots')->where('user_id',$user->id)->first(['id','username','enabled','commands']);
        $binding = DB::table('telegram_bindings')->where('user_id',$user->id)->first();
        $accounts = DB::table('accounts')->where('user_id',$user->id)->orderBy('id')->get();
        $state = DB::table('service_state')->first();
        $history = DB::table('outbox')->where('binding_id',$binding?->id)->latest('id')
            ->paginate(15,['id','account_id','category','status','attempts','finished_at','available_at'])->withQueryString();
        $commands = Bot::LABELS;
        $allowed = $bot?->commands ? json_decode($bot->commands,true) : Bot::DEFAULTS;
        return view('telegram',compact('tabs','tab','bot','binding','accounts','state','history','commands','allowed'));
    }

    public function connect(Request $request)
    {
        $url = Telegram::webhookUrl();
        abort_unless($url,409);
        $token = $request->validate(['bot_token'=>['required','string','max:128','regex:/^[1-9]\d{0,18}:[A-Za-z0-9_-]{20,100}$/D']])['bot_token'];
        $user = $request->user();
        $lock = Cache::lock('telegram-installation-setup',90);
        if (!$lock->get()) return back()->withErrors(['bot_token'=>'Setup in progress. Try again shortly.']);
        try {
            [$ok,$me] = Telegram::call('getMe',[],$token);
            if (!$ok || ($me['is_bot'] ?? false)!==true || !is_int($me['id'] ?? null)
                || (string)$me['id'] !== explode(':',$token)[0] || !preg_match('/^[A-Za-z0-9_]{5,32}$/D',$me['username'] ?? '')) {
                $this->invalid('Check the token from BotFather and try again.');
            }
            $existing = DB::table('personal_bots')->where('user_id',$user->id)->first();
            if ($existing && $existing->bot_id != $me['id']) $this->invalid('Remove the current bot before linking a different one.');
            if (DB::table('personal_bots')->where('bot_id',$me['id'])->where('user_id','<>',$user->id)->exists()
                || DB::table('telegram_installation')->where('bot_id',$me['id'])->exists()
                || (string)$me['id'] === explode(':',(string)config('dawn.token'))[0]) {
                $this->invalid('This bot is already in use. Choose a dedicated bot.');
            }
            if (!$existing && DB::table('telegram_bindings')->where('user_id',$user->id)->exists()) {
                $this->invalid('Unlink the previous chat before pairing a personal bot.');
            }
            $endpoint = $url.'/'.$me['id'];
            if ($error = Telegram::registrationConflict($endpoint,$token)) $this->invalid($error);
            [$ok,$accepted] = Telegram::call('setWebhook',['url'=>$endpoint,
                'secret_token'=>Telegram::personalSecret($token),'allowed_updates'=>['message','callback_query']],$token);
            if (!$ok || $accepted!==true) $this->invalid('Webhook registration was not confirmed. Try connecting again.');
            DB::transaction(function () use ($user,$token,$me) {
                User::whereKey($user->id)->where('suspended',false)->lockForUpdate()->firstOrFail();
                $old = DB::table('personal_bots')->where('user_id',$user->id)->lockForUpdate()->first();
                abort_if($old && $old->bot_id != $me['id'],409);
                DB::table('personal_bots')->updateOrInsert(['user_id'=>$user->id],
                    ['bot_id'=>$me['id'],'username'=>$me['username'],'token'=>Crypt::encryptString($token),'enabled'=>true]);
            },3);
        } finally {
            $lock->release();
        }
        if (!$existing) return app(Workspace::class)->link($request,'start');
        return redirect('/telegram?tab=accounts')->with('status','Bot token updated.');
    }

    public function manage(Request $request, string $action)
    {
        if ($action !== 'remove') return $this->apply($request,$action);

        $lock = Cache::lock('telegram-installation-setup',90);
        if (!$lock->get()) return back()->withErrors(['bot_token'=>'Setup in progress. Try again shortly.']);
        try {
            return $this->apply($request,$action);
        } finally {
            $lock->release();
        }
    }

    private function apply(Request $request, string $action)
    {
        $user = $request->user();
        $data = $request->validate(['commands'=>'sometimes|array','commands.*'=>'string|in:'.implode(',',array_keys(Bot::LABELS))]);
        if ($action==='remove') $request->validate(['current_password'=>'required|current_password']);
        $key = 'test-'.Str::uuid();
        $bot = DB::transaction(function () use ($user,$action,$request,$data,$key) {
            $owner = User::whereKey($user->id)->where('suspended',false)->lockForUpdate()->firstOrFail();
            $query = DB::table('personal_bots')->where('user_id',$owner->id);
            $bot = (clone $query)->lockForUpdate()->firstOrFail();
            $binding = DB::table('telegram_bindings')->where(['user_id'=>$owner->id,'bot_scope'=>$bot->id]);
            if ($action==='remove') {
                $binding->delete();
                $query->delete();
            } elseif ($action==='switch') {
                $query->update(['enabled'=>$request->boolean('enabled')]);
            } elseif ($action==='commands') {
                $query->update(['commands'=>json_encode(array_values(array_unique(['accounts', ...($data['commands'] ?? [])])))]);
            } elseif ($action==='test') {
                abort_unless($bot->enabled && $binding->whereNotNull('confirmed_at')->exists(),409);
                Outbox::event($owner,'test','TEST · Your private DawnSync chat is connected.',$key);
            }
            return $bot;
        },3);
        if ($action==='test') {
            app(Outbox::class)->drain($key);
            return redirect('/telegram?tab=history')->with('status','Check your test delivery below.');
        }
        if ($action==='remove') {
            $token = Crypt::decryptString($bot->token);
            [$ok,$info] = Telegram::call('getWebhookInfo',[],$token);
            if ($ok && ($info['url'] ?? '')===Telegram::webhookUrl().'/'.$bot->bot_id) {
                [$ok] = Telegram::call('deleteWebhook',[],$token);
            }
            return redirect('/telegram')->with('status',$ok ? 'Bot removed.' : 'Bot removed. Telegram could not confirm webhook removal.');
        }
        if ($action==='menu') {
            $enabled = $bot->commands ? json_decode($bot->commands,true) : Bot::DEFAULTS;
            $items = [['command'=>'help','description'=>'Open DawnSync menu']];
            foreach (Bot::LABELS as $command=>$label) {
                if (in_array($command,$enabled,true)) $items[] = ['command'=>$command,'description'=>$label];
            }
            [$ok] = Telegram::call('setMyCommands',['commands'=>$items],Crypt::decryptString($bot->token));
            if (!$ok) return back()->withErrors(['menu'=>'Telegram could not confirm the menu update.']);
        }
        return back()->with('status','Telegram settings saved.');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['bot_token'=>$message]);
    }
}
