<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\DataFixtures;

use App\Entity\Comment;
use App\Entity\Health\Appointment;
use App\Entity\Health\HealthProfessional;
use App\Entity\Health\HealthUnit;
use App\Entity\Health\Patient;
use App\Entity\Health\SanitaryTransport;
use App\Entity\Post;
use App\Entity\Tag;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\AbstractUnicodeString;
use Symfony\Component\String\Slugger\SluggerInterface;

use function Symfony\Component\String\u;

final class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly SluggerInterface $slugger,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->loadUsers($manager);
        $this->loadTags($manager);
        $this->loadPosts($manager);
        $this->loadOperationalNotices($manager);
        $this->loadHealthFixtures($manager);
    }

    private function loadUsers(ObjectManager $manager): void
    {
        foreach ($this->getUserData() as [$fullname, $username, $password, $email, $roles]) {
            $user = new User();
            $user->setFullName($fullname);
            $user->setUsername($username);
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));
            $user->setEmail($email);
            $user->setRoles($roles);

            $manager->persist($user);

            $this->addReference($username, $user);
        }

        $manager->flush();
    }

    private function loadTags(ObjectManager $manager): void
    {
        foreach ($this->getTagData() as $name) {
            $tag = new Tag($name);

            $manager->persist($tag);

            $this->addReference('tag-'.$name, $tag);
        }

        $manager->flush();
    }

    private function loadPosts(ObjectManager $manager): void
    {
        foreach ($this->getPostData() as [$title, $slug, $summary, $content, $publishedAt, $author, $tags]) {
            $post = new Post();
            $post->setTitle($title);
            $post->setSlug($slug);
            $post->setSummary($summary);
            $post->setContent($content);
            $post->setPublishedAt($publishedAt);
            $post->setAuthor($author);
            $post->addTag(...$tags);

            foreach (range(1, 5) as $i) {
                $comment = new Comment();
                $comment->setAuthor($this->getReference('john_user', User::class));
                $comment->setContent($this->getRandomText(random_int(255, 512)));
                $comment->setPublishedAt(new \DateTimeImmutable('now + '.$i.'seconds'));

                $post->addComment($comment);
            }

            $manager->persist($post);
        }

        $manager->flush();
    }

    /**
     * @return array<array{string, string, string, string, array<string>}>
     */
    private function getUserData(): array
    {
        return [
            // $userData = [$fullname, $username, $password, $email, $roles];
            ['Jane Doe', 'jane_admin', 'kitten', 'jane_admin@symfony.com', [User::ROLE_ADMIN]],
            ['Tom Doe', 'tom_admin', 'kitten', 'tom_admin@symfony.com', [User::ROLE_ADMIN]],
            ['John Doe', 'john_user', 'kitten', 'john_user@symfony.com', [User::ROLE_USER]],
        ];
    }

    /**
     * @return string[]
     */
    private function getTagData(): array
    {
        return [
            'lorem',
            'ipsum',
            'consectetur',
            'adipiscing',
            'incididunt',
            'labore',
            'voluptate',
            'dolore',
            'pariatur',
            'educacao',
            'saude',
            'sincronizacao',
            'operacao',
            'avisos',
            'interno',
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}>
     */
    private function getHealthUnitData(): array
    {
        return [
            ['central', 'Central Municipal de Regulacao', 'CNES-10001', 'Rua da Regulacao, 10', 'Ana Gestora', 'UBS', 'Ativa'],
            ['hemodialise', 'Clinica Municipal de Hemodialise', 'CNES-10002', 'Avenida da Saude, 220', 'Carlos Diretor', 'Clinica especializada', 'Ativa'],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}>
     */
    private function getHealthProfessionalData(): array
    {
        return [
            ['marina-nefro', 'Marina Nefrologista', 'CRM-44551', 'Nefrologia', 'hemodialise', 'Seg a Sex 07h-13h', 'Ativo'],
            ['joao-clinico', 'Joao Clinico', 'CRM-55220', 'Clinica geral', 'central', 'Seg a Sex 13h-19h', 'Ativo'],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}>
     */
    private function getPatientData(): array
    {
        return [
            ['maria-silva', 'Maria da Silva', 'CNS-990011', '1982-04-12', 'hemodialise', '(83) 99999-0101', 'Em atendimento'],
            ['pedro-santos', 'Pedro dos Santos', 'CPF-12345678901', '1975-09-03', 'central', '(83) 99999-0202', 'Ativo'],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    private function getAppointmentData(): array
    {
        return [
            ['maria-silva', 'marina-nefro', 'Nefrologia', 'tomorrow 08:30', 'Consulta', 'Agendado'],
            ['pedro-santos', 'joao-clinico', 'Clinica geral', 'tomorrow 14:00', 'Retorno', 'Confirmado'],
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    private function getSanitaryTransportData(): array
    {
        return [
            ['maria-silva', 'Residencia Maria', 'Clinica Municipal de Hemodialise', 'today', 'Ambulancia 01', 'Alta'],
            ['pedro-santos', 'Residencia Pedro', 'Central Municipal de Regulacao', 'tomorrow', 'Van Saude 02', 'Media'],
        ];
    }

    private function loadOperationalNotices(ObjectManager $manager): void
    {
        foreach ($this->getOperationalNoticeData() as [$title, $summary, $content, $daysAgo, $authorReference, $tagNames]) {
            $post = new Post();
            $post->setTitle($title);
            $post->setSlug((string) $this->slugger->slug($title)->lower());
            $post->setSummary($summary);
            $post->setContent($content);
            $post->setPublishedAt(new \DateTimeImmutable(sprintf('now - %d days', $daysAgo)));
            $post->setAuthor($this->getReference($authorReference, User::class));
            $post->addTag(...$this->getTagsByNames($tagNames));

            $manager->persist($post);
        }

        $manager->flush();
    }

    private function loadHealthFixtures(ObjectManager $manager): void
    {
        foreach ($this->getHealthUnitData() as [$reference, $unitName, $cnesCode, $address, $managerName, $unitType, $status]) {
            $unit = new HealthUnit();
            $unit->setUnitName($unitName);
            $unit->setCnesCode($cnesCode);
            $unit->setAddress($address);
            $unit->setManagerName($managerName);
            $unit->setUnitType($unitType);
            $unit->setStatus($status);

            $manager->persist($unit);
            $this->addReference('health_unit_'.$reference, $unit);
        }

        $manager->flush();

        foreach ($this->getHealthProfessionalData() as [$reference, $fullName, $licenseNumber, $specialty, $unitReference, $shiftSchedule, $status]) {
            $professional = new HealthProfessional();
            $professional->setFullName($fullName);
            $professional->setLicenseNumber($licenseNumber);
            $professional->setSpecialty($specialty);
            $professional->setHealthUnit($this->getReference('health_unit_'.$unitReference, HealthUnit::class));
            $professional->setShiftSchedule($shiftSchedule);
            $professional->setStatus($status);

            $manager->persist($professional);
            $this->addReference('health_professional_'.$reference, $professional);
        }

        $manager->flush();

        foreach ($this->getPatientData() as [$reference, $fullName, $documentNumber, $birthDate, $unitReference, $primaryContact, $status]) {
            $patient = new Patient();
            $patient->setFullName($fullName);
            $patient->setDocumentNumber($documentNumber);
            $patient->setBirthDate(new \DateTimeImmutable($birthDate));
            $patient->setReferenceUnit($this->getReference('health_unit_'.$unitReference, HealthUnit::class));
            $patient->setPrimaryContact($primaryContact);
            $patient->setStatus($status);

            $manager->persist($patient);
            $this->addReference('health_patient_'.$reference, $patient);
        }

        $manager->flush();

        foreach ($this->getAppointmentData() as [$patientReference, $professionalReference, $specialty, $appointmentAt, $appointmentType, $status]) {
            $appointment = new Appointment();
            $appointment->setPatient($this->getReference('health_patient_'.$patientReference, Patient::class));
            $appointment->setProfessional($this->getReference('health_professional_'.$professionalReference, HealthProfessional::class));
            $appointment->setSpecialty($specialty);
            $appointment->setAppointmentAt(new \DateTimeImmutable($appointmentAt));
            $appointment->setAppointmentType($appointmentType);
            $appointment->setStatus($status);

            $manager->persist($appointment);
        }

        foreach ($this->getSanitaryTransportData() as [$patientReference, $origin, $destination, $transportDate, $vehicle, $priority]) {
            $transport = new SanitaryTransport();
            $transport->setPatient($this->getReference('health_patient_'.$patientReference, Patient::class));
            $transport->setOrigin($origin);
            $transport->setDestination($destination);
            $transport->setTransportDate(new \DateTimeImmutable($transportDate));
            $transport->setVehicle($vehicle);
            $transport->setPriority($priority);

            $manager->persist($transport);
        }

        $manager->flush();
    }

    /**
     * @return array<int, array{0: string, 1: AbstractUnicodeString, 2: string, 3: string, 4: \DateTimeImmutable, 5: User, 6: array<Tag>}>
     *
     * @throws \Exception
     */
    private function getPostData(): array
    {
        $posts = [];

        foreach ($this->getPhrases() as $i => $title) {
            // $postData = [$title, $slug, $summary, $content, $publishedAt, $author, $tags, $comments];
            $posts[] = [
                $title,
                $this->slugger->slug($title)->lower(),
                $this->getRandomText(),
                $this->getPostContent(),
                new \DateTimeImmutable('now - '.$i.'days')->setTime(random_int(8, 17), random_int(7, 49), random_int(0, 59)),
                // Ensure that the first post is written by Jane Doe to simplify tests
                $this->getReference(['jane_admin', 'tom_admin'][0 === $i ? 0 : random_int(0, 1)], User::class),
                $this->getRandomTags(),
            ];
        }

        return $posts;
    }

    /**
     * @return string[]
     */
    private function getPhrases(): array
    {
        return [
            'Lorem ipsum dolor sit amet consectetur adipiscing elit',
            'Pellentesque vitae velit ex',
            'Mauris dapibus risus quis suscipit vulputate',
            'Eros diam egestas libero eu vulputate risus',
            'In hac habitasse platea dictumst',
            'Morbi tempus commodo mattis',
            'Ut suscipit posuere justo at vulputate',
            'Ut eleifend mauris et risus ultrices egestas',
            'Aliquam sodales odio id eleifend tristique',
            'Urna nisl sollicitudin id varius orci quam id turpis',
            'Nulla porta lobortis ligula vel egestas',
            'Curabitur aliquam euismod dolor non ornare',
            'Sed varius a risus eget aliquam',
            'Nunc viverra elit ac laoreet suscipit',
            'Pellentesque et sapien pulvinar consectetur',
            'Ubi est barbatus nix',
            'Abnobas sunt hilotaes de placidus vita',
            'Ubi est audax amicitia',
            'Eposs sunt solems de superbus fortis',
            'Vae humani generis',
            'Diatrias tolerare tanquam noster caesium',
            'Teres talis saepe tractare de camerarius flavum sensorem',
            'Silva de secundus galatae demitto quadra',
            'Sunt accentores vitare salvus flavum parses',
            'Potus sensim ad ferox abnoba',
            'Sunt seculaes transferre talis camerarius fluctuies',
            'Era brevis ratione est',
            'Sunt torquises imitari velox mirabilis medicinaes',
            'Mineralis persuadere omnes finises desiderium',
            'Bassus fatalis classiss virtualiter transferre de flavum',
        ];
    }

    private function getRandomText(int $maxLength = 255): string
    {
        $phrases = $this->getPhrases();
        shuffle($phrases);

        do {
            $text = u('. ')->join($phrases)->append('.');
            array_pop($phrases);
        } while ($text->length() > $maxLength);

        return $text;
    }

    private function getPostContent(): string
    {
        return <<<'MARKDOWN'
            Lorem ipsum dolor sit amet consectetur adipisicing elit, sed do eiusmod tempor
            incididunt ut labore et **dolore magna aliqua**: Duis aute irure dolor in
            reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur.
            Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia
            deserunt mollit anim id est laborum.

              * Ut enim ad minim veniam
              * Quis nostrud exercitation *ullamco laboris*
              * Nisi ut aliquip ex ea commodo consequat

            Praesent id fermentum lorem. Ut est lorem, fringilla at accumsan nec, euismod at
            nunc. Aenean mattis sollicitudin mattis. Nullam pulvinar vestibulum bibendum.
            Class aptent taciti sociosqu ad litora torquent per conubia nostra, per inceptos
            himenaeos. Fusce nulla purus, gravida ac interdum ut, blandit eget ex. Duis a
            luctus dolor.

            Integer auctor massa maximus nulla scelerisque accumsan. *Aliquam ac malesuada*
            ex. Pellentesque tortor magna, vulputate eu vulputate ut, venenatis ac lectus.
            Praesent ut lacinia sem. Mauris a lectus eget felis mollis feugiat. Quisque
            efficitur, mi ut semper pulvinar, urna urna blandit massa, eget tincidunt augue
            nulla vitae est.

            Ut posuere aliquet tincidunt. Aliquam erat volutpat. **Class aptent taciti**
            sociosqu ad litora torquent per conubia nostra, per inceptos himenaeos. Morbi
            arcu orci, gravida eget aliquam eu, suscipit et ante. Morbi vulputate metus vel
            ipsum finibus, ut dapibus massa feugiat. Vestibulum vel lobortis libero. Sed
            tincidunt tellus et viverra scelerisque. Pellentesque tincidunt cursus felis.
            Sed in egestas erat.

            Aliquam pulvinar interdum massa, vel ullamcorper ante consectetur eu. Vestibulum
            lacinia ac enim vel placerat. Integer pulvinar magna nec dui malesuada, nec
            congue nisl dictum. Donec mollis nisl tortor, at congue erat consequat a. Nam
            tempus elit porta, blandit elit vel, viverra lorem. Sed sit amet tellus
            tincidunt, faucibus nisl in, aliquet libero.
            MARKDOWN;
    }

    /**
     * @return array<Tag>
     *
     * @throws \Exception
     */
    private function getRandomTags(): array
    {
        $tagNames = $this->getTagData();
        shuffle($tagNames);
        $selectedTags = \array_slice($tagNames, 0, random_int(2, 4));

        return array_map(
            fn ($tagName) => $this->getReference('tag-'.$tagName, Tag::class),
            $selectedTags
        );
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: int, 4: string, 5: array<string>}>
     */
    private function getOperationalNoticeData(): array
    {
        return [
            [
                'Atualizacao do transporte escolar offline-first',
                'O modulo Educacao passa a operar com foco em presenca automatica e sincronizacao posterior.',
                <<<'MARKDOWN'
                A operacao escolar do VEREDAS Core agora considera o fluxo offline-first como padrao.

                * listas de embarque seguem para o Edge antes da viagem;
                * confirmacoes retornam ao Core pelo contrato `sync_event`;
                * o mural interno passa a centralizar avisos operacionais do modulo Educacao.
                MARKDOWN,
                45,
                'jane_admin',
                ['educacao', 'sincronizacao', 'avisos'],
            ],
            [
                'Checklist minimo para saida da garagem',
                'Motorista, monitor, rota planejada e conectividade local devem ser validados antes da partida.',
                <<<'MARKDOWN'
                A equipe operacional deve validar os seguintes itens antes do inicio da viagem:

                * motorista autenticado;
                * monitor autenticado;
                * rota carregada;
                * Edge local em funcionamento;
                * fila de sincronizacao pronta para receber eventos.
                MARKDOWN,
                46,
                'tom_admin',
                ['educacao', 'operacao', 'interno'],
            ],
            [
                'Contrato inicial de sincronizacao homologado',
                'O Core agora aceita `eventId`, `event`, `edgeId`, `occurredAt` e `payload` como envelope minimo.',
                <<<'MARKDOWN'
                O contrato inicial de sincronizacao entre Edge e Core foi consolidado para a primeira iteracao.

                * o Core persiste eventos em `sync_event`;
                * `eventId` garante idempotencia basica;
                * `context.module` pode identificar o modulo de negocio de origem.
                MARKDOWN,
                47,
                'jane_admin',
                ['sincronizacao', 'avisos', 'interno'],
            ],
        ];
    }

    /**
     * @param string[] $tagNames
     *
     * @return array<Tag>
     */
    private function getTagsByNames(array $tagNames): array
    {
        return array_map(
            fn (string $tagName) => $this->getReference('tag-'.$tagName, Tag::class),
            $tagNames
        );
    }
}
