<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityLoginControllerTest extends WebTestCase
{
    public function testPublicLoginDoesNotExposeDevelopmentAccessMaterial(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/pt_BR/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[rel="manifest"][href$="/admin.webmanifest"]');
        self::assertSelectorExists('form[action="/pt_BR/login"] input[name="_csrf_token"]');
        self::assertSelectorExists('input[name="_username"][autocomplete="username"]');
        self::assertSelectorExists('input[name="_password"][autocomplete="current-password"]');

        $html = $crawler->html();
        foreach (['john_user', 'jane_admin', 'tom_admin', 'kitten', 'doctrine:fixtures:load', 'app:add-user'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
    }
}
