<?php
namespace App\Provider;
final class ManualProvider
{
    public const NAME = 'Manual record';
    public const AVAILABILITY = 'Add a nickname, then sign in with ChatGPT to sync usage and schedule warm-ups.';
    public function capabilities(): array { return ['reminder','manual_usage']; }
}
