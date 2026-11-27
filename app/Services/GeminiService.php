<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class GeminiService
{
    private const MAX_INLINE_BYTES = 15728640; // 15 MB raw bytes before base64 encoding

    private const CONNECT_TIMEOUT_SECONDS = 10;

    private const RESPONSE_TIMEOUT_SECONDS = 45;

    /**
     * Send a text-only prompt to Gemini.
     *
     * @return array{ok: bool, text: ?string, error: ?string, status: ?int}
     */
    public function generateText(string $prompt, ?string $systemInstruction = null): array
    {
        return $this->sendGenerateContent([
            ['text' => $prompt],
        ], $systemInstruction);
    }

    /**
     * Request structured JSON output from Gemini using responseMimeType and optional schema.
     *
     * @param  ?array<string, mixed>  $responseSchema
     * @return array{ok: bool, data: ?array<string, mixed>, text: ?string, error: ?string, status: ?int}
     */
    public function generateStructuredJson(string $prompt, ?array $responseSchema = null, ?string $systemInstruction = null): array
    {
        $generationConfig = [
            'responseMimeType' => 'application/json',
        ];

        if ($responseSchema !== null) {
            $generationConfig['responseSchema'] = $responseSchema;
        }

        $result = $this->sendGenerateContent([
            ['text' => $prompt],
        ], $systemInstruction, $generationConfig);

        if (! $result['ok'] || $result['text'] === null) {
            return [
                'ok' => false,
                'data' => null,
                'text' => $result['text'],
                'error' => $result['error'],
                'status' => $result['status'],
            ];
        }

        $rawText = trim($result['text']);
        if (str_starts_with($rawText, '```')) {
            $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $rawText) ?? $rawText;
        }

        $decoded = json_decode(trim($rawText), true);

        if (! is_array($decoded)) {
            return [
                'ok' => false,
                'data' => null,
                'text' => $result['text'],
                'error' => 'Gemini returned invalid JSON for structured extraction.',
                'status' => $result['status'],
            ];
        }

        return [
            'ok' => true,
            'data' => $decoded,
            'text' => $result['text'],
            'error' => null,
            'status' => $result['status'],
        ];
    }

    /**
     * Send a prompt along with an inline PDF or image file to Gemini.
     *
     * @return array{ok: bool, text: ?string, error: ?string, status: ?int}
     */
    public function generateFromFile(string $prompt, string $mimeType, string $rawBytes, ?string $systemInstruction = null): array
    {
        if ($rawBytes === '') {
            return $this->errorResult('Cannot process an empty file with Gemini.');
        }

        if (strlen($rawBytes) > self::MAX_INLINE_BYTES) {
            return $this->errorResult('File exceeds the 15 MB inline processing limit for Gemini.');
        }

        return $this->sendGenerateContent([
            ['text' => $prompt],
            [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data' => base64_encode($rawBytes),
                ],
            ],
        ], $systemInstruction);
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     * @param  array<string, mixed>  $generationConfig
     * @return array{ok: bool, text: ?string, error: ?string, status: ?int}
     */
    private function sendGenerateContent(array $parts, ?string $systemInstruction = null, array $generationConfig = []): array
    {
        $apiKey = trim((string) config('services.gemini.api_key'));
        $model = trim((string) config('services.gemini.model', 'gemini-3.1-flash-lite'));
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        if ($apiKey === '') {
            return $this->errorResult('Gemini API key is not configured.');
        }

        if ($model === '') {
            return $this->errorResult('Gemini model is not configured.');
        }

        $payload = [
            'contents' => [
                ['parts' => $parts],
            ],
        ];

        if ($generationConfig !== []) {
            $payload['generationConfig'] = $generationConfig;
        }

        if ($systemInstruction !== null && trim($systemInstruction) !== '') {
            $payload['system_instruction'] = [
                'parts' => [['text' => trim($systemInstruction)]],
            ];
        }

        $endpoint = "{$baseUrl}/models/{$model}:generateContent";

        // Retry once only on transient connection or 5xx errors; never retry invalid credentials or 429s.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                    ->timeout(self::RESPONSE_TIMEOUT_SECONDS)
                    ->withHeaders([
                        'x-goog-api-key' => $apiKey,
                        'Content-Type' => 'application/json',
                    ])
                    ->post($endpoint, $payload);
            } catch (ConnectionException) {
                if ($attempt === 1) {
                    continue;
                }

                return $this->errorResult('Gemini request timed out or could not connect to the provider.');
            }

            if ($response->successful()) {
                return $this->parseSuccessResponse($response);
            }

            $status = $response->status();

            if ($attempt === 1 && in_array($status, [500, 502, 503, 504], true)) {
                continue;
            }

            return $this->mapErrorResponse($response);
        }

        return $this->errorResult('Gemini service could not complete the request.');
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string, status: ?int}
     */
    private function parseSuccessResponse(Response $response): array
    {
        $json = $response->json();

        if (! is_array($json)) {
            return $this->errorResult('Gemini returned a malformed JSON response.', $response->status());
        }

        $parts = data_get($json, 'candidates.0.content.parts');

        if (! is_array($parts)) {
            return $this->errorResult('Gemini returned no readable content candidates.', $response->status());
        }

        $textChunks = [];
        foreach ($parts as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && trim($part['text']) !== '') {
                $textChunks[] = trim($part['text']);
            }
        }

        $combinedText = trim(implode("\n\n", $textChunks));

        if ($combinedText === '') {
            return $this->errorResult('Gemini returned an empty response.', $response->status());
        }

        return [
            'ok' => true,
            'text' => $combinedText,
            'error' => null,
            'status' => $response->status(),
        ];
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string, status: ?int}
     */
    private function mapErrorResponse(Response $response): array
    {
        $status = $response->status();
        $providerMessage = strtolower((string) data_get($response->json(), 'error.message', ''));

        if (in_array($status, [401, 403], true) || str_contains($providerMessage, 'api key')) {
            return $this->errorResult('Gemini API authentication failed. Please check the configured API key.', $status);
        }

        if ($status === 429 || str_contains($providerMessage, 'quota') || str_contains($providerMessage, 'rate limit')) {
            return $this->errorResult('Gemini API rate limit or quota exceeded. Please try again later.', $status);
        }

        if ($status === 404) {
            return $this->errorResult('The configured Gemini model is unavailable or unsupported.', $status);
        }

        if ($status >= 500) {
            return $this->errorResult('Gemini service is temporarily unavailable. Please try again later.', $status);
        }

        return $this->errorResult("Gemini request failed with HTTP {$status}.", $status);
    }

    /**
     * @return array{ok: bool, text: ?string, error: ?string, status: ?int}
     */
    private function errorResult(string $message, ?int $status = null): array
    {
        return [
            'ok' => false,
            'text' => null,
            'error' => $message,
            'status' => $status,
        ];
    }
}
