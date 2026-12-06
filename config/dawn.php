<?php
return [
    'codex_binary' => env('DAWNSYNC_CODEX_BINARY'),
    'version' => '0.2.3',
    'token' => env('TELEGRAM_BOT_TOKEN'),
    'webhook' => env('TELEGRAM_WEBHOOK_SECRET'),
    'precision' => max(1, (int) env('DAWNSYNC_CRON_MINUTES', 5)),
];
