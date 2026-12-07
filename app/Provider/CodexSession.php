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
        if (!is_dir($dir)) throw new SignInRequired();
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
            $refreshed = false;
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
                        $error = $event['error'];
                        $unauthorized = ($error['code'] ?? null) === 401
                            || preg_match('/\b401\b|unauthorized|token (expired|revoked)|refresh_token_(expired|reused|invalidated)/i',
                                $error['message'] ?? '');
                        if ($unauthorized && in_array($id,[3,4,5,6],true)) {
                            if ($refreshed) throw new SignInRequired();
                            $refreshed = true;
                            $send('account/read', 5, ['refreshToken'=>true]);
                            continue;
                        }
                        if (in_array($id,[4,6],true) && $account) return [$account, null];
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
                    } elseif ($id === 3 || $id === 5) {
                        $account = $result['account'] ?? null;
                        if (($account['type'] ?? '') !== 'chatgpt' || empty($account['email'])) {
                            throw new SignInRequired();
                        }
                        $account['providerUserId'] = $result['userId'] ?? null;
                        $send('account/rateLimits/read', $refreshed ? 6 : 4);
                    } elseif (in_array($id, [4,6], true) && $account) {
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
