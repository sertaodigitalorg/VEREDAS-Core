<?php

namespace App\Tests\Controller\Module;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HubControllerTest extends WebTestCase
{
    public function testHubShowsMotoristaAndSupervisorAccessButtons(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/pt_BR/modules');

        self::assertResponseIsSuccessful();

        $supervisorLink = $crawler->filter('a[href="http://localhost:4403"]');
        self::assertSame(1, $supervisorLink->count());
        self::assertSame('Acessar PWA Supervisor', trim($supervisorLink->text()));

        $motoristaLink = $crawler->filter('a[href="http://localhost:4402"]');
        self::assertSame(1, $motoristaLink->count());
        self::assertSame('Acessar PWA Motorista', trim($motoristaLink->text()));
    }
}
