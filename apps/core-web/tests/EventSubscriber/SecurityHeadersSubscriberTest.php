<?php

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\EventSubscriber\SecurityHeadersSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeadersSubscriberTest extends WebTestCase
{
    #[DataProvider('publicAndApiRoutes')]
    public function testPublicAndApiRoutesIncludeBaselineSecurityHeaders(string $path): void
    {
        $client = self::createClient();
        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        $this->assertSecurityHeaders($client->getResponse());
    }

    public static function publicAndApiRoutes(): iterable
    {
        yield 'public home' => ['/pt_BR'];
        yield 'public login' => ['/pt_BR/login'];
        yield 'public blog' => ['/pt_BR/blog/'];
        yield 'api health' => ['/api/v1/health'];
        yield 'api meta' => ['/api/v1/meta'];
    }

    public function testAuthenticatedAdminRouteIncludesBaselineSecurityHeaders(): void
    {
        $client = self::createClient();
        $admin = new User();
        $admin->setUsername('hdr_adm_'.bin2hex(random_bytes(4)));
        $admin->setFullName('Admin Headers');
        $admin->setEmail($admin->getUsername().'@example.test');
        $admin->setPassword('unused');
        $admin->setRoles([User::ROLE_ADMIN]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($admin);
        $em->flush();

        $client->loginUser($admin);
        $client->request('GET', '/pt_BR/admin/dashboard');

        self::assertResponseIsSuccessful();
        $this->assertSecurityHeaders($client->getResponse());
    }

    private function assertSecurityHeaders(Response $response): void
    {
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        self::assertSame(SecurityHeadersSubscriber::PERMISSIONS_POLICY, $response->headers->get('Permissions-Policy'));

        $csp = (string) $response->headers->get('Content-Security-Policy');
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
        self::assertStringContainsString("manifest-src 'self'", $csp);
        self::assertStringContainsString("script-src 'self' 'unsafe-inline' data:", $csp);
    }
}
