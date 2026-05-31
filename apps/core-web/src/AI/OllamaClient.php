<?php

namespace App\AI;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OllamaClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $ollamaBaseUrl,
        private readonly string $ollamaModel,
    ) {
    }

    /**
     * @return array{ok: bool, models: int, error: ?string}
     */
    public function health(): array
    {
        try {
            $response = $this->httpClient->request('GET', rtrim($this->ollamaBaseUrl, '/').'/api/tags', [
                'timeout' => 6,
            ]);
            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);

            if (200 !== $statusCode) {
                return [
                    'ok' => false,
                    'models' => 0,
                    'error' => 'Ollama retornou status '.$statusCode.'.',
                ];
            }

            $models = isset($data['models']) && \is_array($data['models']) ? \count($data['models']) : 0;

            return [
                'ok' => true,
                'models' => $models,
                'error' => null,
            ];
        } catch (TransportExceptionInterface $exception) {
            return [
                'ok' => false,
                'models' => 0,
                'error' => 'Nao foi possivel conectar ao Ollama: '.$exception->getMessage(),
            ];
        }
    }

    /**
     * @return array{ok: bool, text: string, error: ?string, model: string}
     */
    public function ask(string $prompt): array
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->ollamaBaseUrl, '/').'/api/generate', [
                'json' => [
                    'model' => $this->ollamaModel,
                    'prompt' => $prompt,
                    'stream' => false,
                    'options' => [
                        'temperature' => 0.2,
                    ],
                ],
                'timeout' => 60,
            ]);

            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);

            if (200 !== $statusCode) {
                return [
                    'ok' => false,
                    'text' => '',
                    'error' => 'Ollama retornou status '.$statusCode.'.',
                    'model' => $this->ollamaModel,
                ];
            }

            return [
                'ok' => true,
                'text' => (string) ($data['response'] ?? ''),
                'error' => null,
                'model' => (string) ($data['model'] ?? $this->ollamaModel),
            ];
        } catch (TransportExceptionInterface $exception) {
            return [
                'ok' => false,
                'text' => '',
                'error' => 'Falha de comunicacao com Ollama: '.$exception->getMessage(),
                'model' => $this->ollamaModel,
            ];
        }
    }
}
