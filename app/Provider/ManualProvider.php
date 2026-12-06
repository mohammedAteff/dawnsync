<?php
namespace App\Provider;
final class ManualProvider
{
    public const NAME = 'Manual record';
    public const AVAILABILITY = 'Record usage manually. Connect a ChatGPT subscription to send a Codex warm-up and read its morning brief in Activity.';
    public function capabilities(): array { return ['reminder','manual_usage']; }
}
