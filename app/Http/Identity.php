<?php
namespace App\Http;
use App\Domains\Notifications\Telegram;
use App\Identity\Codes;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

final class Identity
{
    private function session(Request $r,User $u): void
    {
        Auth::login($u); $r->session()->regenerate();
        $r->session()->put('epoch',(int)$u->epoch);
    }
    public function register(Request $r)
    {
        $data=$r->validate(['username'=>'required|alpha_dash:ascii|max:64|unique:users','display_name'=>'nullable|string|max:80','email'=>'nullable|email|max:254','timezone'=>'required|timezone:all','password'=>'required|string|min:12|max:72|confirmed']);
        [$u,$codes]=DB::transaction(function () use ($data) {
            $state=DB::table('service_state')->lockForUpdate()->first();
            abort_unless($state->registration && !$state->maintenance,403,'Registration is closed.');
            $u=User::create($data)->refresh();
            return [$u,Codes::issue($u,'password')];
        });
        $this->session($r,$u);
        return response()->view('codes',compact('codes'))->header('Cache-Control','no-store');
    }
    public function login(Request $r)
    {
        $data=$r->validate(['username'=>'required|string|max:64','password'=>'required|string|max:200']);
        if (!Auth::attempt($data+['suspended'=>false])) throw ValidationException::withMessages(['username'=>'Sign-in details were not accepted.']);
        $r->session()->regenerate(); $r->session()->put('epoch',(int)$r->user()->epoch);
        return redirect('/');
    }
    public function recover(Request $r)
    {
        $d=$r->validate(['username'=>'required|string|max:64','code'=>'required|string|max:64','password'=>'required|string|min:12|max:72|confirmed']);
        DB::transaction(function () use ($d) {
            $u=User::where(['username'=>$d['username'],'suspended'=>false])->lockForUpdate()->first();
            if (!$u || !Codes::consume($u,'password',$d['code'])) throw ValidationException::withMessages(['code'=>'Recovery details were not accepted.']);
            $u->password=$d['password']; $u->epoch++; $u->save();
        });
        return redirect('/login')->with('status','Password changed. Sign in again.');
    }
    public function settings(Request $r)
    {
        $d=$r->validate(['display_name'=>'nullable|string|max:80','email'=>'nullable|email|max:254','timezone'=>'required|timezone:all','theme'=>'required|in:light,dark,system','clock'=>'required|in:12,24','time'=>'required|date_format:H:i','wake'=>'required|date_format:H:i']);
        $estimate=$r->validate(['window_minutes'=>'nullable|integer|between:1,1440','remaining_minutes'=>'nullable|required_with:window_minutes|integer|between:0,1440']);
        if (isset($estimate['window_minutes']) && $estimate['remaining_minutes']>$estimate['window_minutes'])
            throw ValidationException::withMessages(['remaining_minutes'=>'Time remaining must fit within your estimated window.']);
        $u=$r->user(); $u->fill($d);
        $prefs=array_intersect_key($d,array_flip(['theme','clock','time','wake']));
        if (Telegram::webhookUrl() && ($r->has('telegram_preferences') || DB::table('telegram_bindings')->where('user_id',$u->id)->exists()) && !DB::table('personal_bots')->where('user_id',$u->id)->exists()) {
            foreach (['commands','controls','reminder','attention','schedule','service'] as $key) $prefs[$key]=$r->boolean($key);
        }
        $u->preferences=array_merge($u->preferences??[],$prefs,$estimate); $u->save();
        return back()->with('status','Preferences saved.');
    }
    public function theme(Request $r)
    {
        $data = $r->validate(['theme' => 'required|in:system,light,dark']);
        $user = $r->user();
        $user->preferences = array_merge($user->preferences ?? [], $data);
        $user->save();
        return back();
    }

    public function sensitive(Request $r,string $action)
    {
        $r->validate(['current_password'=>'required|current_password']); $u=$r->user();
        if ($action==='codes') return response()->view('codes',['codes'=>Codes::issue($u,'password')])->header('Cache-Control','no-store');
        if ($action==='password') {
            $r->validate(['password'=>'required|string|min:12|max:72|confirmed']);
            $u->password=$r->password; $u->epoch++; $u->save(); return $this->logout($r);
        }
        abort_unless($action==='delete' && !$u->admin,403);
        DB::transaction(function () use ($u) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            foreach (DB::table('accounts')->where('user_id',$u->id)->whereNotNull('codex_profile')->lockForUpdate()->pluck('codex_profile') as $profile) {
                $dir=app(\App\Provider\CodexClient::class)->directory($profile);
                DB::afterCommit(fn()=>\Illuminate\Support\Facades\File::deleteDirectory($dir));
            }
            DB::table('audit')->where('subject',$u->id)->update(['subject'=>null]); $u->delete(); });
        return $this->logout($r);
    }
    public function verify(Request $r)
    {
        abort_unless($r->user()->admin,403); $d=$r->validate(['code'=>'required|string|max:64']);
        DB::transaction(function () use ($r,$d) {
            $u=User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            $recovered=Codes::consume($u,'mfa',$d['code']);
            $step=$recovered ? false : (new Google2FA)->verifyKeyNewer($u->totp_secret,$d['code'],$u->last_totp,1);
            if (!$step && !$recovered) throw ValidationException::withMessages(['code'=>'Code expired or invalid.']);
            if ($step) { $u->last_totp=$step; $u->save(); }
        });
        $r->session()->regenerate(); $r->session()->put('mfa_until',time()+900);
        return redirect($r->input('return_to')==='telegram' ? '/settings#telegram' : '/admin');
    }
    public function logout(Request $r)
    {
        Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken(); return redirect('/login');
    }
}
