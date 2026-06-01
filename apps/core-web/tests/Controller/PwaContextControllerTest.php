<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PwaContextControllerTest extends WebTestCase
{
    public function testPwaHubContext(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/pwa/hub');

        $this->assertResponseIsSuccessful();

        $payload = json_decode($client->getResponse()->getContent() ?: '{}', true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('VEREDAS-PWA', $payload['name']);
        $this->assertSame('edge-first-web-fallback', $payload['strategy']);
        $this->assertCount(4, $payload['items']);
    }

    public function testRoleSpecificPwaContext(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/pwa/context/aluno');

        $this->assertResponseIsSuccessful();

        $payload = json_decode($client->getResponse()->getContent() ?: '{}', true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('aluno', $payload['role']);
        $this->assertSame(['edge', 'web'], $payload['priority']);
        $this->assertSame('http://localhost:9080/api/v1/context', $payload['edge']['context']);
        $this->assertSame('http://localhost:4401', $payload['web']['portalAluno']);
    }

    public function testUnknownRoleReturnsNotFound(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/pwa/context/inexistente');

        $this->assertResponseStatusCodeSame(404);

        $payload = json_decode($client->getResponse()->getContent() ?: '{}', true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('not_found', $payload['error']);
    }
}