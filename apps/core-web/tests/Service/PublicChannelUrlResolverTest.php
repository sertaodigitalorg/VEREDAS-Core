<?php

namespace App\Tests\Service;

use App\Service\PublicChannelUrlResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublicChannelUrlResolverTest extends TestCase
{
    public static function destinations(): iterable
    {
        yield 'same origin prefix' => ['/canais/aluno/', false, '/canais/aluno/'];
        yield 'public subdomain' => ['https://portal.example.org/base/gestor/', false, 'https://portal.example.org/base/gestor/'];
        yield 'local opt-in' => ['http://localhost:4402/', true, 'http://localhost:4402/'];
        yield 'local prohibited' => ['https://localhost:4402/', false, null];
        yield 'IPv4 loopback' => ['https://127.0.0.1:4402', false, null];
        yield 'IPv6 loopback' => ['https://[::1]:4402', false, null];
        yield 'private address' => ['https://10.0.0.9:4402', false, null];
        yield 'internal service' => ['https://pwa-manager', false, null];
        yield 'internal suffix' => ['https://pwa-manager.internal/', false, null];
        yield 'credentials' => ['https://name:password@portal.example.org/', false, null];
        yield 'insecure public URL' => ['http://portal.example.org/', false, null];
        yield 'scheme relative' => ['//localhost:4402', false, null];
        yield 'backslash' => ['/\\localhost:4402', false, null];
        yield 'missing URL' => ['', false, null];
    }

    #[DataProvider('destinations')]
    public function testResolvesOnlyAllowedDestinations(string $url, bool $allowLocal, ?string $expected): void
    {
        $resolver = new PublicChannelUrlResolver(['student' => $url], $allowLocal);
        self::assertSame($expected, $resolver->resolve('student'));
        self::assertNull($resolver->resolve('unknown'));
    }
}
