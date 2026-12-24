<?php

namespace App\Api\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces an explicit CORS origin allowlist instead of wildcard responses.
 */
final class ApiCorsPolicy
{
    /** @var list<string> */
    private array $allowedOrigins;

    public function __construct(
        string $apiAllowedOrigins = '',
        string $motoristaPwaOrigin = '',
        string $supervisorPwaOrigin = '',
        string $managerPwaOrigin = '',
    ) {
        $candidates = array_merge(
            explode(',', $apiAllowedOrigins),
            [$motoristaPwaOrigin, $supervisorPwaOrigin, $managerPwaOrigin],
        );

        $normalized = [];
        foreach ($candidates as $origin) {
            $value = rtrim(trim($origin), '/');
            if ('' !== $value && '*' !== $value && preg_match('#^https?://[^/\s]+$#i', $value)) {
                $normalized[$value] = true;
            }
        }

        $this->allowedOrigins = array_keys($normalized);
    }

    public function isAllowedOrigin(?string $origin): bool
    {
        if (null === $origin) {
            return false;
        }

        $normalized = rtrim(trim($origin), '/');

        return '' !== $normalized && \in_array($normalized, $this->allowedOrigins, true);
    }

    public function apply(
        Response $response,
        ?Request $request,
        string $methods = 'GET,POST,OPTIONS',
        string $headers = 'Content-Type, Authorization',
    ): Response {
        $response->headers->set('Vary', 'Origin', false);

        $origin = $request?->headers->get('Origin');
        if ($this->isAllowedOrigin($origin)) {
            $response->headers->set('Access-Control-Allow-Origin', rtrim(trim((string) $origin), '/'));
            $response->headers->set('Access-Control-Allow-Methods', $methods);
            $response->headers->set('Access-Control-Allow-Headers', $headers);
        } else {
            $response->headers->remove('Access-Control-Allow-Origin');
        }

        return $response;
    }
}
