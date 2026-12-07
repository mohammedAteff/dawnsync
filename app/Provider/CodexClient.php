<?php

namespace App\Provider;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class CodexClient
{
    public function directory(string $profile): string
    {
        if (!Str::isUuid($profile)) throw new \InvalidArgumentException('Invalid profile.');
        return storage_path('app/private/codex/'.$profile);
    }

    public function binary(): ?string
    {
        $hosted = base_path('../bin/codex-0.174.0');
        return config('dawn.codex_binary') ?: (is_file($hosted) ? $hosted : (new ExecutableFinder)->find('codex'));
    }

    public function process(string $profile,array $args,string $cwd): Process
    {
        $binary = $this->binary();
        if (!$binary || !is_file($binary)) throw new \RuntimeException('Install the official Codex CLI and set DAWNSYNC_CODEX_BINARY.');
        $env=[];
        $allowed=['PATH','SYSTEMROOT','WINDIR','COMSPEC','PATHEXT','TMP','TEMP','TMPDIR','LANG','LC_ALL','SSL_CERT_FILE','SSL_CERT_DIR'];
        foreach (array_keys(getenv()+$_ENV+$_SERVER) as $key) if (!in_array(strtoupper($key),$allowed,true)) $env[$key]=false;
        $env['TOKIO_WORKER_THREADS']='2';
        $env['RAYON_NUM_THREADS']='1';
        $env['CODEX_HOME']=$this->directory($profile);
        $env['HOME']=$env['USERPROFILE']=$env['CODEX_HOME'];
        return new Process([$binary,'-c','cli_auth_credentials_store="file"','-c','forced_login_method="chatgpt"',...$args],$cwd,$env);
    }

    public function signedIn(string $profile): bool
    {
        $dir=$this->directory($profile);
        if (!is_dir($dir)) return false;
        $check=$this->process($profile,['login','status'],$dir)->setTimeout(5);
        $check->run();
        return $check->isSuccessful() && preg_match('/logged in (?:using|with) chatgpt/i',$check->getOutput().$check->getErrorOutput())===1;
    }

    public function warm(string $profile, ?string $wake, ?callable $onStarted=null): array
    {
        if (!function_exists('proc_open')) return ['blocked','Enable proc_open for cron PHP to run the Codex CLI.',null];
        try {
            if (!$this->signedIn($profile)) return ['authorization required','Sign in to this account’s private Codex profile again.',null];
        } catch (\Throwable) {
            return ['blocked','Check the native Codex CLI path, executable permissions and proc_open in cron PHP.',null];
        }
        $dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'dawnsync-'.Str::uuid();
        try {
            File::ensureDirectoryExists($dir,0700);
            $output=$dir.'/brief.txt';
            $prompt='Write a two-sentence morning preparation brief for a Codex user. Suggest one practical way to prepare the first coding task. '
                .($wake?'The planned wake-up is '.$wake.' UTC. ':'')
                .'Use only this information. Do not use tools, inspect files, or make claims about available usage or reset times.';
            $process=$this->process($profile,['exec','--ignore-user-config','--ephemeral','--skip-git-repo-check',
                '--sandbox','read-only','--disable','shell_tool','-c','approval_policy="never"',
                '-c','model_reasoning_effort="low"','--output-last-message',$output,'-'],$dir);
            $process->setInput($prompt)->setTimeout(30)->disableOutput()->start();
            if ($onStarted) $onStarted();
            $process->wait();
            if ($process->isSuccessful() && is_file($output) && ($brief=trim(File::get($output)))!=='') {
                return ['completed','Codex returned a morning brief.',Str::limit($brief,1200)];
            }
        } catch (\Throwable) {
            // A request may already have reached the provider. Do not log process output or retry.
        } finally {
            if (is_dir($dir)) File::deleteDirectory($dir);
        }
        return ['uncertain','Codex completion could not be confirmed. Review before sending another request.',null];
    }
}
