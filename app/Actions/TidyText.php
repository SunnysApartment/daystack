<?php

namespace App\Actions;

use App\Support\Claude;
use RuntimeException;

class TidyText
{
    public const MAX_CHARS = 20000;

    public const PER_HOUR = 30;

    private const SYSTEM = "You tidy diary entries. Fix spelling, grammar and flow. Keep the writer's voice, meaning, language and line breaks. Never add facts, opinions or new sentences. Reply with the tidied text only.";

    /** @throws RuntimeException on any failure; the message never carries the entry text or the key. */
    public function handle(string $text): string
    {
        return Claude::reply(self::SYSTEM, $text);
    }
}
