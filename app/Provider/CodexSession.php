<?php

namespace App\Provider;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\InputStream;
use RuntimeException;

class CodexSession
{
    public function __construct(private CodexClient $client) {}

    /** A separate app-server process owns each profile's sign-in and token refresh. */
    public function inspect(string $profile, ?callable $showCode = null, ?callable $active = null): array
    {
        $dir = $this->client->directory($profile);
        if ($showCode) File::ensureDirectoryExists($dir, 0700);
        if (!is_dir($dir)) throw new RuntimeException('Missing profile');
        $process = $this->client->process($profile, ['app-server'], $dir);
        $input = new InputStream();
        $send = function (string $method, ?int $id, array $params = []) use ($input) {
            $request = ['method'=>$method, 'params'=>(object)$params];
            if ($id !== null) $request['id'] = $id;
            $input->write(json_encode($request, JSON_THROW_ON_ERROR)."\n");
        };
        $process->setTimeout($showCode ? 570 : 16)->setInput($input)->start();
        try {
            $send('initialize', 1, ['clientInfo'=>['name'=>'dawnsync','version'=>config('dawn.version')]]);
            $buffer = '';
            $login = null;
            $account = null;
            $check = 0;
            while ($process->isRunning()) {
                $process->checkTimeout();
                if ($active && time() >= $check) {
                    if (!$active()) throw new RuntimeException('Cancelled');
                    $check = time()+2;
                }
                $buffer .= $process->getIncrementalOutput();
                $process->clearOutput();
                $process->clearErrorOutput();
                while (($end = strpos($buffer, "\n")) !== false) {
                    $event = json_decode(substr($buffer, 0, $end), true, flags: JSON_THROW_ON_ERROR);
                    $buffer = substr($buffer, $end+1);
                    $id = $event['id'] ?? null;
                    if (isset($event['error'])) {
                        if ($id === 4 && $account) return [$account, null];
                        throw new RuntimeException('Codex request failed');
                    }
                    $result = $event['result'] ?? [];
                    if ($id === 1) {
                        $send('initialized', null);
                        if ($showCode) $send('account/login/start', 2, ['type'=>'chatgptDeviceCode']);
                        else $send('account/read', 3, ['refreshToken'=>false]);
                    } elseif ($id === 2 && $showCode) {
                        if (($result['verificationUrl'] ?? '') !== 'https://auth.openai.com/codex/device'
                            || !preg_match('/^[A-Z0-9-]{6,24}$/D', $result['userCode'] ?? '')
                            || empty($result['loginId'])) throw new RuntimeException('Invalid device challenge');
                        $login = $result['loginId'];
                        $showCode($result['userCode']);
                    } elseif ($login && ($event['method'] ?? '') === 'account/login/completed'
                        && ($event['params']['loginId'] ?? '') === $login) {
                        if (empty($event['params']['success'])) throw new RuntimeException('Sign-in failed');
                        $send('account/read', 3, ['refreshToken'=>false]);
                    } elseif ($id === 3) {
                        $account = $result['account'] ?? null;
                        if (($account['type'] ?? '') !== 'chatgpt' || empty($account['email'])) {
                            throw new RuntimeException('Sign-in required');
                        }
                        $send('account/rateLimits/read', 4);
                    } elseif ($id === 4 && $account) {
                        return [$account, $result['rateLimitsByLimitId']['codex'] ?? $result['rateLimits'] ?? null];
                    }
                }
                usleep(50000);
            }
            throw new RuntimeException('Codex exited');
        } finally {
            $input->close();
            $process->stop(1);
        }
    }
}
