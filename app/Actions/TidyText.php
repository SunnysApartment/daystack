<?php

namespace App\Actions;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TidyText
{
    public const MAX_CHARS = 20000;

    public const PER_HOUR = 30;

    private const SYSTEM = "You tidy diary entries. Fix spelling, grammar and flow. Keep the writer's voice, meaning, language and line breaks. Never add facts, opinions or new sentences. Reply with the tidied text only.";

    /** @throws RuntimeException on any failure; the message never carries the entry text or the key. */
    public function handle(string $text): string
    {
        try {
            $response = Http::withHeaders([
                'x-api-key' => (string) config('services.anthropic.key'),
                'anthropic-version' => '2023-06-01',
            ])->timeout(30)->post('https://api.anthropic.com/v1/messages', [
                'model' => config('services.anthropic.model'),
                'max_tokens' => 16000,
                'output_config' => ['effort' => 'low'], // the model thinks adaptively by default; tidying needs little
                'system' => self::SYSTEM,
                'messages' => [['role' => 'user', 'content' => $text]],
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Tidy request failed.');
        }

        // A cut-off answer (stop_reason max_tokens) must never pass for the whole entry. Thinking blocks may come first.
        $tidied = $response->successful() && $response->json('stop_reason') === 'end_turn'
            ? trim(collect($response->json('content'))->where('type', 'text')->pluck('text')->implode('')) : '';

        return $tidied !== '' ? $tidied : throw new RuntimeException('Tidy request failed.');
    }
}
