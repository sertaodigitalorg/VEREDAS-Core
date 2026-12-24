<?php

namespace App\Api\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Authenticates Edge device sync calls using constant-time bearer token validation.
 * Fail-closed when no tokens are configured.
 */
final class EdgeDeviceAuthenticator
{
    /** @var array<string, string> edgeId => token */
    private array $deviceTokens = [];

    private ?string $sharedToken = null;

    public function __construct(string $edgeSyncTokens = '', string $edgeSyncToken = '')
    {
        $rawMap = trim($edgeSyncTokens);
        if ('' !== $rawMap) {
            if (str_starts_with($rawMap, '{')) {
                try {
                    $decoded = json_decode($rawMap, true, 16, \JSON_THROW_ON_ERROR);
                    if (\is_array($decoded)) {
                        foreach ($decoded as $edgeId => $token) {
                            if (\is_string($edgeId) && '' !== trim($edgeId) && \is_string($token) && '' !== trim($token)) {
                                $this->deviceTokens[trim($edgeId)] = trim($token);
                            }
                        }
                    }
                } catch (\JsonException) {
                    // Fail-closed on malformed JSON token map.
                }
            } else {
                foreach (explode(',', $rawMap) as $entry) {
                    $parts = explode(':', trim($entry), 2);
                    if (2 === \count($parts) && '' !== trim($parts[0]) && '' !== trim($parts[1])) {
                        $this->deviceTokens[trim($parts[0])] = trim($parts[1]);
                    }
                }
            }
        }

        $fallback = trim($edgeSyncToken);
        if ('' !== $fallback) {
            $this->sharedToken = $fallback;
        }
    }

    /**
     * @return array{status: 'authenticated'|'unauthorized', boundEdgeId: ?string}
     */
    public function authenticate(Request $request): array
    {
        $token = $this->extractBearerToken($request);
        if (null === $token) {
            return ['status' => 'unauthorized', 'boundEdgeId' => null];
        }

        foreach ($this->deviceTokens as $edgeId => $expectedToken) {
            if (hash_equals($expectedToken, $token)) {
                return ['status' => 'authenticated', 'boundEdgeId' => $edgeId];
            }
        }

        if (null !== $this->sharedToken && hash_equals($this->sharedToken, $token)) {
            return ['status' => 'authenticated', 'boundEdgeId' => null];
        }

        return ['status' => 'unauthorized', 'boundEdgeId' => null];
    }

    public function isAuthorizedForEdge(?string $boundEdgeId, string $payloadEdgeId): bool
    {
        if (null === $boundEdgeId) {
            return true;
        }

        return hash_equals($boundEdgeId, $payloadEdgeId);
    }

    private function extractBearerToken(Request $request): ?string
    {
        $header = trim((string) $request->headers->get('Authorization', ''));
        if (!preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            return null;
        }

        return $matches[1];
    }
}
