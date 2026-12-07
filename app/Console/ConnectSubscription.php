<?php

namespace App\Console;

use App\Models\User;
use App\Provider\{CodexClient, CodexSession, SubscriptionIdentity};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class ConnectSubscription extends Command
{
    protected $signature='dawn:connect {username} {account}';
    protected $description='Enroll one DawnSync account with the official Codex device sign-in';

    public function handle(CodexClient $client): int
    {
        $user=User::where('username',$this->argument('username'))->where('suspended',false)->firstOrFail();
        $owned=DB::table('accounts')->where(['id'=>$this->argument('account'),'user_id'=>$user->id]);
        $a=(clone $owned)->firstOrFail();
        if ($a->codex_profile) { $this->error('Disconnect the current subscription in Accounts before connecting another.'); return 1; }
        $profile=(string)Str::uuid();
        $dir=$client->directory($profile);
        File::ensureDirectoryExists($dir,0700);
        $saved=false;
        try {
            $process=$client->process($profile,['login','--device-auth'],$dir)->setTimeout(600);
            $process->run(fn($type,$buffer)=>$this->output->write($buffer));
            if (!$process->isSuccessful() || !$client->signedIn($profile)) { $this->error('ChatGPT subscription sign-in was not confirmed.'); return 1; }
            [$identity] = app(CodexSession::class)->inspect($profile);
            $saved=DB::transaction(function () use ($user,$owned,$profile,$a,$identity) {
                $owner=User::whereKey($user->id)->lockForUpdate()->first();
                if (!$owner || $owner->suspended || SubscriptionIdentity::duplicate($owner->id,$a->id,$identity)) return false;
                return $owned->whereNull('codex_profile')->update(['codex_profile'=>$profile,
                    'codex_identity'=>$identity['email'],'subscription_key'=>SubscriptionIdentity::key($identity)])===1;
            },3);
            if (!$saved) { $this->error('This account changed or the subscription is already linked.'); return 1; }
            $this->info('Subscription connected. You can now send a warm-up from Accounts.'); return 0;
        } catch (\Throwable) {
            $this->error('Check the official Codex CLI path and device-login support on this host.'); return 1;
        } finally {
            if (!$saved) File::deleteDirectory($dir);
        }
    }
}
