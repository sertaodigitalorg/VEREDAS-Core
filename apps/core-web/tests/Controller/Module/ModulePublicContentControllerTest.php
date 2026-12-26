<?php

namespace App\Tests\Controller\Module;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ModulePublicContentControllerTest extends WebTestCase
{
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    public static function editorRoles(): iterable
    {
        yield 'administrador' => [User::ROLE_ADMIN];
        yield 'gestor' => [User::ROLE_MANAGER];
        yield 'time tecnico' => [User::ROLE_OPERATIONS_TECHNICIAN];
    }

    public static function unauthorizedRoles(): iterable
    {
        yield 'supervisor' => [User::ROLE_SUPERVISOR];
        yield 'usuario comum' => [User::ROLE_USER];
    }

    public function testPublicModulePagesShareStandardLayoutAndDefaultSidebarOrder(): void
    {
        $client = self::createClient();

        $edu = $client->request('GET', '/pt_BR/modules/education');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[rel="manifest"][href="/home.webmanifest"]');
        self::assertSelectorTextContains('h1', 'Modulo Educacao');
        self::assertSame(['related', 'infoPrimary', 'infoSecondary'], $this->extractDataAttributes($edu, '[data-sidebar-card]', 'data-sidebar-card'));
        self::assertSame(['journey', 'notices', 'channels'], $this->extractDataAttributes($edu, '[data-center-section]', 'data-center-section'));
        self::assertSame(['student', 'driver', 'supervisor'], $this->extractDataAttributes($edu, '[data-channel-card]', 'data-channel-card'));

        $health = $client->request('GET', '/pt_BR/modules/health');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[rel="manifest"][href="/home.webmanifest"]');
        self::assertSelectorTextContains('h1', 'Modulo Saude');
        self::assertSame(['related', 'infoPrimary', 'infoSecondary'], $this->extractDataAttributes($health, '[data-sidebar-card]', 'data-sidebar-card'));
        self::assertSame(['journey', 'notices', 'channels'], $this->extractDataAttributes($health, '[data-center-section]', 'data-center-section'));
        self::assertSame(['patient', 'driver', 'supervisor'], $this->extractDataAttributes($health, '[data-channel-card]', 'data-channel-card'));

        // Public module pages must not emit localhost links when PUBLIC_PWA_ALLOW_LOCAL=0 (default test env)
        self::assertStringNotContainsString('localhost', $edu->html());
        self::assertStringNotContainsString('localhost', $health->html());
    }

    #[DataProvider('editorRoles')]
    public function testAuthorizedRolesCanPreviewCustomizeReorderUploadAndRestoreIndependently(string $role): void
    {
        $client = self::createClient();
        $editor = $this->createUser($role);
        $client->loginUser($editor);

        $crawler = $client->request('GET', '/pt_BR/admin/layout/modulos/education');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[aria-current="page"][href="/pt_BR/admin/layout/modulos"]');

        $payload = $this->readCurrentFormFields($crawler);

        // Preview with reordered sections & custom texts + uploaded image (does not publish yet)
        $tmpPng = tempnam(sys_get_temp_dir(), 'veredas_mod_');
        self::assertNotFalse($tmpPng);
        file_put_contents($tmpPng, base64_decode(self::ONE_PIXEL_PNG_BASE64, true));
        $upload = new UploadedFile($tmpPng, 'banner.png', 'image/png', null, true);

        $previewPayload = $payload;
        $previewPayload['action'] = 'preview';
        $previewPayload['title'] = 'Transporte Escolar Municipal';
        $previewPayload['step1'] = 'Cadastrar estudantes e rotas escolares.';
        $previewPayload['studentTitle'] = 'Portal do Estudante';
        $previewPayload['driverVisible'] = '0';
        unset($previewPayload['driverVisible']);
        $previewPayload['centerOrder_channelsPosition'] = '1';
        $previewPayload['centerOrder_journeyPosition'] = '2';
        $previewPayload['centerOrder_noticesPosition'] = '3';
        $previewPayload['sidebarOrder_infoPrimaryPosition'] = '1';
        $previewPayload['sidebarOrder_infoSecondaryPosition'] = '2';
        $previewPayload['sidebarOrder_relatedPosition'] = '3';
        $previewPayload['channelsOrder_supervisorPosition'] = '1';
        $previewPayload['channelsOrder_studentPosition'] = '2';
        $previewPayload['channelsOrder_driverPosition'] = '3';
        $previewPayload['imageAlt'] = 'Ilustracao do modulo educacao';

        $previewCrawler = $client->request('POST', '/pt_BR/admin/layout/modulos/education', $previewPayload, ['image' => $upload]);
        @unlink($tmpPng);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('section[aria-label="Prévia do módulo"]');
        self::assertSelectorTextContains('section[aria-label="Prévia do módulo"] h1', 'Transporte Escolar Municipal');

        // Public page still shows original defaults before save
        $client->request('GET', '/pt_BR/modules/education');
        self::assertSelectorTextContains('h1', 'Modulo Educacao');

        // Save using imageDraft produced by preview
        $draftId = $previewCrawler->filter('input[name="imageDraft"]')->first()->attr('value');
        self::assertNotSame('', $draftId);

        $savePayload = $previewPayload;
        $savePayload['action'] = 'save';
        $savePayload['_token'] = $previewCrawler->filter('input[name="_token"]')->first()->attr('value');
        $savePayload['imageDraft'] = $draftId;
        unset($savePayload['removeImage']);

        $client->request('POST', '/pt_BR/admin/layout/modulos/education', $savePayload);
        self::assertResponseRedirects('/pt_BR/admin/layout/modulos', 303);

        // Verify Education updated independently while Health stays unchanged
        $client->restart();
        $edu = $client->request('GET', '/pt_BR/modules/education');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Transporte Escolar Municipal');
        self::assertSelectorExists('.page-hero img[alt="Ilustracao do modulo educacao"]');
        self::assertSelectorTextContains('[data-center-section="journey"]', 'Cadastrar estudantes e rotas escolares.');
        self::assertSelectorTextContains('[data-channel-card="student"]', 'Portal do Estudante');
        self::assertSame(['channels', 'journey', 'notices'], $this->extractDataAttributes($edu, '[data-center-section]', 'data-center-section'));
        self::assertSame(['infoPrimary', 'infoSecondary', 'related'], $this->extractDataAttributes($edu, '[data-sidebar-card]', 'data-sidebar-card'));
        self::assertSame(['supervisor', 'student'], $this->extractDataAttributes($edu, '[data-channel-card]', 'data-channel-card'));

        $health = $client->request('GET', '/pt_BR/modules/health');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Modulo Saude');
        self::assertSelectorNotExists('.page-hero img');
        self::assertSame(['related', 'infoPrimary', 'infoSecondary'], $this->extractDataAttributes($health, '[data-sidebar-card]', 'data-sidebar-card'));

        // Health editor loads independently with its own module defaults
        $client->loginUser($editor);
        $client->request('GET', '/pt_BR/admin/layout/modulos/health');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Gestão de layout — Saúde');

        // Restore Education defaults
        $afterSave = $client->request('GET', '/pt_BR/admin/layout/modulos/education');
        self::assertStringContainsString($editor->getUserIdentifier(), $afterSave->text());

        $token = $afterSave->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', '/pt_BR/admin/layout/modulos/education', [
            '_token' => $token,
            'action' => 'restore',
            'confirm_restore' => '1',
        ]);
        self::assertResponseRedirects('/pt_BR/admin/layout/modulos', 303);

        $client->restart();
        $restored = $client->request('GET', '/pt_BR/modules/education');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Modulo Educacao');
        self::assertSelectorNotExists('.page-hero img');
        self::assertSame(['related', 'infoPrimary', 'infoSecondary'], $this->extractDataAttributes($restored, '[data-sidebar-card]', 'data-sidebar-card'));
    }

    #[DataProvider('unauthorizedRoles')]
    public function testUnauthorizedRolesReceiveForbidden(string $role): void
    {
        $client = self::createClient();
        $user = $this->createUser($role);
        $client->loginUser($user);

        $client->request('GET', '/pt_BR/admin/layout/modulos/education');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/pt_BR/admin/layout/modulos/health');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousUserRedirectsToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/pt_BR/admin/layout/modulos/health');
        self::assertResponseRedirects('/pt_BR/login', 302);
    }

    private function createUser(string $role): User
    {
        $user = new User();
        $user->setUsername('mod_ed_'.bin2hex(random_bytes(4)));
        $user->setFullName('Editor Modulo');
        $user->setEmail($user->getUsername().'@example.test');
        $user->setPassword('unused');
        $user->setRoles([$role]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function readCurrentFormFields(Crawler $crawler): array
    {
        $form = $crawler->filter('form[method="post"]')->first();
        $fields = [];

        foreach ($form->filter('input[name], textarea[name]') as $node) {
            $name = $node->getAttribute('name');
            $type = strtolower($node->getAttribute('type'));
            if (in_array($type, ['submit', 'button', 'file'], true)) {
                continue;
            }
            if ('checkbox' === $type) {
                if ($node->hasAttribute('checked')) {
                    $fields[$name] = $node->getAttribute('value') ?: '1';
                }
                continue;
            }
            $fields[$name] = 'textarea' === $node->nodeName ? $node->textContent : $node->getAttribute('value');
        }

        foreach ($form->filter('select[name]') as $select) {
            $name = $select->getAttribute('name');
            foreach ($select->getElementsByTagName('option') as $option) {
                if ($option->hasAttribute('selected')) {
                    $fields[$name] = $option->getAttribute('value');
                    break;
                }
            }
        }

        return $fields;
    }

    /**
     * @return list<string>
     */
    private function extractDataAttributes(Crawler $crawler, string $selector, string $attribute): array
    {
        $values = [];
        foreach ($crawler->filter($selector) as $node) {
            $value = $node->getAttribute($attribute);
            if ('' !== $value) {
                $values[] = $value;
            }
        }

        return $values;
    }
}
