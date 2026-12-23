<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class OllamaService
{
    private string $baseUrl;

    private string $defaultModel;

    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.ollama.base_url', 'http://127.0.0.1:11434'), '/');
        $this->defaultModel = (string) config('services.ollama.default_model', 'llama3.2:3b');
        $this->timeout = (int) config('services.ollama.timeout', 120);
    }

    /**
     * Fetch available chat models from Ollama, excluding embedding models.
     * Returns an empty array if Ollama is offline or unreachable.
     *
     * @return list<string>
     */
    public function listModels(): array
    {
        try {
            $response = Http::timeout(5)
                ->acceptJson()
                ->get("{$this->baseUrl}/api/tags");

            if ($response->failed()) {
                return [];
            }

            $models = $response->json('models', []);

            if (! is_array($models)) {
                return [];
            }

            $names = [];

            foreach ($models as $model) {
                $name = is_array($model) ? ($model['name'] ?? null) : null;

                if (is_string($name) && $name !== '' && stripos($name, 'embed') === false) {
                    $names[] = $name;
                }
            }

            return array_values($names);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Send chat messages to Ollama and return the assistant's reply text.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     */
    public function chat(
        string $model,
        array $messages,
        array $options = [],
        ?string $format = null
    ): string {
        $payload = [
            'model' => $model !== '' ? $model : $this->defaultModel,
            'messages' => $messages,
            'stream' => false,
        ];

        // Filter opsi yang bernilai null sebelum dikirim ke Ollama
        $filteredOptions = array_filter(
            $options,
            static fn (mixed $value): bool => $value !== null
        );

        // Mapping max_tokens -> num_predict (standar API Ollama)
        if (array_key_exists('max_tokens', $filteredOptions)) {
            $filteredOptions['num_predict'] = (int) $filteredOptions['max_tokens'];
            unset($filteredOptions['max_tokens']);
        }

        // Tetap backward-compatible: hanya kirim key 'options' jika tidak kosong
        if ($filteredOptions !== []) {
            $payload['options'] = $filteredOptions;
        }

        if ($format !== null && $format !== '') {
            $payload['format'] = $format;
        }

        try {
            $response = Http::timeout($this->timeout)
                ->acceptJson()
                ->asJson()
                ->post("{$this->baseUrl}/api/chat", $payload);
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Gagal terhubung ke server Ollama: '.$e->getMessage(),
                0,
                $e
            );
        }

        if ($response->failed()) {
            $errorDetail = $response->json('error') ?? $response->body();

            throw new RuntimeException(
                'Ollama mengembalikan error (HTTP '.$response->status().'): '.$errorDetail
            );
        }

        $content = $response->json('message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('Response dari Ollama tidak valid atau kosong.');
        }

        return $content;
    }
}