<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Thin client for the Ollama local HTTP API.
 * Worker calls this to moderate messages. No framework, no external deps.
 */
final class Ollama
{
    /**
     * Call Ollama in chat mode with JSON format enforced. Returns the parsed
     * response array, or null on failure.
     *
     * @param string $system  System prompt.
     * @param string $user    User message to classify.
     * @param int    $timeout Seconds.
     */
    public static function chatJson(string $system, string $user, int $timeout = 30): ?array
    {
        $host = rtrim((string)Config::get('OLLAMA_HOST', 'http://localhost:11434'), '/');
        $model = (string)Config::get('OLLAMA_MODEL', 'llama3.1:8b');

        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $user],
            ],
            'format' => 'json',
            'stream' => false,
            'options' => [
                'temperature' => 0.2,
                'num_ctx'     => 2048,
            ],
        ];

        $ch = curl_init($host . '/api/chat');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            error_log('[Ollama] curl error: ' . $err);
            return null;
        }
        if ($code !== 200) {
            error_log("[Ollama] non-200 status: {$code}: " . substr((string)$body, 0, 500));
            return null;
        }

        $decoded = json_decode((string)$body, true);
        if (!is_array($decoded) || !isset($decoded['message']['content'])) {
            error_log('[Ollama] unexpected response shape: ' . substr((string)$body, 0, 500));
            return null;
        }

        $content = trim((string)$decoded['message']['content']);
        $innerJson = json_decode($content, true);
        if (!is_array($innerJson)) {
            // Ollama sometimes wraps JSON in code fences despite format=json
            $content = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $content);
            $innerJson = json_decode($content, true);
        }
        if (!is_array($innerJson)) {
            error_log('[Ollama] inner content is not JSON: ' . substr($content, 0, 500));
            return null;
        }

        return $innerJson;
    }
}
