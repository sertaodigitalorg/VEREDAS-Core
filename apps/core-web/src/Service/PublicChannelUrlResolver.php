<?php

namespace App\Service;

final class PublicChannelUrlResolver
{
    /** @param array<string, string> $urls */
    public function __construct(private readonly array $urls, private readonly bool $allowLocal)
    {
    }

    public function resolve(string $channel): ?string
    {
        $url = trim($this->urls[$channel] ?? '');
        if ('' === $url || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '/')) {
            return preg_match('#^/(?!/)[a-zA-Z0-9_./~-]*$#D', $url) ? $url : null;
        }

        $parts = parse_url($url);
        if (false === filter_var($url, FILTER_VALIDATE_URL)
            || !isset($parts['host'], $parts['scheme'])
            || isset($parts['user']) || isset($parts['pass'])
        ) {
            return null;
        }
        $host = rtrim(strtolower($parts['host']), '.');
        $ip = trim($host, '[]');
        $localHost = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        if ($localHost && $this->allowLocal && in_array($parts['scheme'], ['http', 'https'], true)) {
            return $url;
        }
        if ('https' !== $parts['scheme']) {
            return null;
        }
        if (false !== filter_var($ip, FILTER_VALIDATE_IP)) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) ? $url : null;
        }
        if (!preg_match('/\.[a-z][a-z0-9-]*$/D', $host)
            || preg_match('/\.(localhost|local|internal|test|invalid|lan|home|corp)$/D', $host)
        ) {
            return null;
        }

        return $url;
    }
}
