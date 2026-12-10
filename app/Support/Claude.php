<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Claude
{
    /** @throws RuntimeException on any failure; the message never carries the member's text or the key. */
    public static function reply(string $system, string $text, int $timeout = 30): string
    {
        try {
            $response = Http::withHeaders([
                'x-api-key' => (string) config('services.anthropic.key'),
                'anthropic-version' => '2023-06-01',
            ])->timeout($timeout)->post('https://api.anthropic.com/v1/messages', [
                'model' => config('services.anthropic.model'),
                'max_tokens' => 16000,
                'output_config' => ['effort' => 'low'], // the model thinks adaptively by default; these jobs need little
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $text]],
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Claude request failed.');
        }

        // A cut-off answer (stop_reason max_tokens) must never pass for the whole. Thinking blocks may come first.
        $reply = $response->successful() && $response->json('stop_reason') === 'end_turn'
            ? trim(collect($response->json('content'))->where('type', 'text')->pluck('text')->implode('')) : '';

        return $reply !== '' ? $reply : throw new RuntimeException('Claude request failed.');
    }
}
