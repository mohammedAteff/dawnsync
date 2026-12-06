<?php

namespace App\Console;

use App\Models\User;
use App\Provider\CodexClient;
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
            $saved=DB::transaction(function () use ($user,$owned,$profile) {
                $owner=User::whereKey($user->id)->lockForUpdate()->first();
                return $owner && !$owner->suspended && $owned->whereNull('codex_profile')->update(['codex_profile'=>$profile])===1;
            },3);
            if (!$saved) { $this->error('This account changed during enrollment.'); return 1; }
            $this->info('Subscription connected. You can now send a warm-up from Accounts.'); return 0;
        } catch (\Throwable) {
            $this->error('Check the official Codex CLI path and device-login support on this host.'); return 1;
        } finally {
            if (!$saved) File::deleteDirectory($dir);
        }
    }
}
