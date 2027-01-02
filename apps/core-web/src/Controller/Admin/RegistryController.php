<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Controller\Admin;

use App\Education\RegistryCatalog;
use App\Entity\Education\AbstractEducationEntity;
use App\Entity\Operations\Driver;
use App\Entity\Operations\Supervisor;
use App\Entity\User;
use App\Form\EducationEntityType;
use App\Pagination\Paginator;
use App\Service\AccountLifecycleManager;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverOrganizationManager;
use App\Service\ModuleAccessResolver;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
final class RegistryController extends AbstractController
{
    /** @var list<string> */
    private const MANAGER_ALLOWED_SLUGS = ['motoristas', 'monitores', 'veiculos', 'gestores'];

    public function __construct(
        private readonly RegistryCatalog $catalog,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AuthorizationGrantManager $grants,
        private readonly DriverOrganizationManager $driverOrganizations,
        private readonly ModuleAccessResolver $moduleAccess,
        private readonly AccountLifecycleManager $accountLifecycle,
    ) {
    }

    /**
     * Renders the education hub as a card-based entry point for all module registries.
     */
    #[Route('/education', name: 'admin_education_hub', methods: ['GET'])]
    public function educationHub(): Response
    {
        $this->assertModuleAccess('education');

        return $this->renderHub(
            'Hub de Educacao',
            'Cadastros do modulo educacao organizados em cards para abrir a pagina de gestao de cada dominio.',
            'Modulo educacao',
            'admin_education_registry',
            $this->catalog->education(),
        );
    }

    /**
     * Renders the common operational registry hub shared by multiple modules.
     */
    #[Route('/base-operacional', name: 'admin_operations_hub', methods: ['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function operationsHub(): Response
    {
        $movedToManagementOrSettings = ['monitores', 'gestores', 'usuarios-internos', 'perfis-permissoes', 'dispositivos-edge'];
        $registries = array_values(array_filter(
            $this->catalog->shared(),
            static fn (array $registry): bool => !\in_array($registry['slug'], $movedToManagementOrSettings, true),
        ));

        return $this->renderHub(
            'Operacional',
            'Cadastros e atalhos compartilhados entre educacao e demais modulos do VEREDAS Core.',
            'Cadastros comuns',
            'admin_operations_registry',
            $registries,
        );
    }

    /**
     * Renders the health hub as a card-based entry point for health module registries.
     */
    #[Route('/gestor', name: 'admin_manager_hub', methods: ['GET'])]
    public function managerHub(): Response
    {
        if (!$this->isGranted(User::ROLE_ADMIN) && !$this->isGranted(User::ROLE_MANAGER)) {
            throw $this->createAccessDeniedException();
        }

        $cards = [];
        foreach (self::MANAGER_ALLOWED_SLUGS as $slug) {
            $cards[$slug] = $this->findSharedRegistry($slug);
        }

        return $this->render('admin/manager/hub.html.twig', [
            'cards' => $cards,
        ]);
    }

    #[Route('/health', name: 'admin_health_hub', methods: ['GET'])]
    public function healthHub(): Response
    {
        $this->assertModuleAccess('health');

        return $this->renderHub(
            'Hub de Saude',
            'Cadastros do modulo saude para organizar atendimento, equipes e operacao assistencial.',
            'Modulo saude',
            'admin_health_registry',
            $this->catalog->health(),
        );
    }

    /**
     * Renders the management page for a single education registry.
     */
    #[Route('/education/{slug}', name: 'admin_education_registry', methods: ['GET'])]
    public function educationRegistry(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
    ): Response {
        $this->assertModuleAccess('education');
        $registry = $this->findEducationRegistry($slug);

        $filters = [
            'q' => trim((string) $request->query->get('q', '')),
            'status' => $this->normalizeStatus((string) $request->query->get('status', 'active')),
            'sort' => $this->normalizeSort((string) $request->query->get('sort', 'updatedAt')),
            'direction' => $this->normalizeDirection((string) $request->query->get('direction', 'desc')),
        ];

        $paginator = new Paginator($this->buildRegistryQuery($entityManager, $registry, $filters))
            ->paginate(max(1, $request->query->getInt('page', 1)));

        return $this->render('admin/registry/index.html.twig', [
            'registry' => $registry,
            'paginator' => $paginator,
            'filters' => $filters,
            'rows' => $this->buildRegistryRows($paginator->getResults(), $registry),
            'indexRoute' => 'admin_education_registry',
            'newRoute' => 'admin_education_registry_new',
            'showRoute' => 'admin_education_registry_show',
            'editRoute' => 'admin_education_registry_edit',
            'inactivateRoute' => 'admin_education_registry_inactivate',
            'hubRoute' => 'admin_education_hub',
        ]);
    }

    #[Route('/education/{slug}/new', name: 'admin_education_registry_new', methods: ['GET', 'POST'])]
    public function educationNew(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
    ): Response {
        $this->assertModuleAccess('education');
        $registry = $this->findEducationRegistry($slug);
        $record = $this->instantiateRegistryEntity($registry);

        return $this->handleRegistryForm($request, $entityManager, $registry, $record, true, 'admin_education_registry', 'admin_education_registry_inactivate');
    }

    #[Route('/education/{slug}/{id}', name: 'admin_education_registry_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function educationShow(EntityManagerInterface $entityManager, string $slug, int $id): Response
    {
        $this->assertModuleAccess('education');

        return $this->renderRegistryDetails($entityManager, $this->findEducationRegistry($slug), $id, 'admin_education_registry', 'admin_education_registry_edit');
    }

    #[Route('/education/{slug}/{id}/edit', name: 'admin_education_registry_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    public function educationEdit(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
        int $id,
    ): Response {
        $this->assertModuleAccess('education');
        $registry = $this->findEducationRegistry($slug);
        $record = $this->findRegistryEntity($entityManager, $registry, $id);

        return $this->handleRegistryForm($request, $entityManager, $registry, $record, false, 'admin_education_registry', 'admin_education_registry_inactivate');
    }

    #[Route('/education/{slug}/{id}/inactivate', name: 'admin_education_registry_inactivate', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function educationInactivate(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
        int $id,
    ): Response {
        $this->assertModuleAccess('education');
        $registry = $this->findEducationRegistry($slug);
        $record = $this->findRegistryEntity($entityManager, $registry, $id);

        /** @var string|null $token */
        $token = $request->getPayload()->get('token');

        if ($this->isCsrfTokenValid('education_inactivate_'.$record->getId(), $token)) {
            $record->setIsActive(false);
            $record->touch();
            $entityManager->flush();
            $this->addFlash('success', 'Registro inativado com sucesso.');
        }

        return $this->redirectToRoute('admin_education_registry', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    /**
     * Renders the management page for a shared operational registry.
     */
    #[Route('/base-operacional/{slug}', name: 'admin_operations_registry', methods: ['GET'])]
    public function operationsRegistry(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
    ): Response {
        $this->assertOperationsAccess($slug);
        $registry = $this->findSharedRegistry($slug);

        if (!isset($registry['entity'])) {
            [$hubTitle, $hubRoute] = $this->hubForSharedSlug($slug);

            return $this->renderResource(
                $registry,
                $hubTitle,
                $hubRoute,
            );
        }

        $filters = [
            'q' => trim((string) $request->query->get('q', '')),
            'status' => $this->normalizeStatus((string) $request->query->get('status', 'active')),
            'sort' => $this->normalizeSort((string) $request->query->get('sort', 'updatedAt')),
            'direction' => $this->normalizeDirection((string) $request->query->get('direction', 'desc')),
        ];

        $paginator = new Paginator($this->buildRegistryQuery($entityManager, $registry, $filters))
            ->paginate(max(1, $request->query->getInt('page', 1)));

        return $this->render('admin/registry/index.html.twig', [
            'registry' => $registry,
            'paginator' => $paginator,
            'filters' => $filters,
            'rows' => $this->buildRegistryRows($paginator->getResults(), $registry),
            'indexRoute' => 'admin_operations_registry',
            'newRoute' => 'admin_operations_registry_new',
            'showRoute' => 'admin_operations_registry_show',
            'editRoute' => 'admin_operations_registry_edit',
            'inactivateRoute' => 'admin_operations_registry_inactivate',
            'hubRoute' => $this->hubForSharedSlug($slug)[1],
            'inactivateTokenPrefix' => 'operations_inactivate',
        ]);
    }

    #[Route('/base-operacional/{slug}/new', name: 'admin_operations_registry_new', methods: ['GET', 'POST'])]
    public function operationsNew(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
    ): Response {
        $this->assertOperationsAccess($slug);
        $registry = $this->findSharedRegistry($slug);
        $record = $this->instantiateRegistryEntity($registry);

        return $this->handleRegistryForm($request, $entityManager, $registry, $record, true, 'admin_operations_registry', 'admin_operations_registry_inactivate', 'operations_inactivate');
    }

    #[Route('/base-operacional/{slug}/{id}', name: 'admin_operations_registry_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function operationsShow(EntityManagerInterface $entityManager, string $slug, int $id): Response
    {
        $this->assertOperationsAccess($slug);

        return $this->renderRegistryDetails($entityManager, $this->findSharedRegistry($slug), $id, 'admin_operations_registry', 'admin_operations_registry_edit');
    }

    #[Route('/base-operacional/{slug}/{id}/edit', name: 'admin_operations_registry_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    public function operationsEdit(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
        int $id,
    ): Response {
        $this->assertOperationsAccess($slug);
        $registry = $this->findSharedRegistry($slug);
        $record = $this->findRegistryEntity($entityManager, $registry, $id);

        return $this->handleRegistryForm($request, $entityManager, $registry, $record, false, 'admin_operations_registry', 'admin_operations_registry_inactivate', 'operations_inactivate');
    }

    #[Route('/base-operacional/{slug}/{id}/inactivate', name: 'admin_operations_registry_inactivate', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function operationsInactivate(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
        int $id,
    ): Response {
        $this->assertOperationsAccess($slug);
        $registry = $this->findSharedRegistry($slug);
        $record = $this->findRegistryEntity($entityManager, $registry, $id);

        /** @var string|null $token */
        $token = $request->getPayload()->get('token');

        if ($this->isCsrfTokenValid('operations_inactivate_'.$record->getId(), $token)) {
            $guardError = $this->accountLifecycle->inactivateGuardError($record);
            if (null !== $guardError) {
                $this->addFlash('danger', $guardError);

                return $this->redirectToRoute('admin_operations_registry', ['slug' => $slug], Response::HTTP_SEE_OTHER);
            }

            $this->accountLifecycle->inactivate($record);
            $entityManager->flush();
            $this->addFlash('success', 'Registro inativado com sucesso.');
        }

        return $this->redirectToRoute('admin_operations_registry', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    /**
     * Renders the management page for a single health registry.
     */
    #[Route('/health/{slug}', name: 'admin_health_registry', methods: ['GET'])]
    public function healthRegistry(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
    ): Response {
        $this->assertModuleAccess('health');
        $registry = $this->findHealthRegistry($slug);

        $filters = [
            'q' => trim((string) $request->query->get('q', '')),
            'status' => $this->normalizeStatus((string) $request->query->get('status', 'active')),
            'sort' => $this->normalizeSort((string) $request->query->get('sort', 'updatedAt')),
            'direction' => $this->normalizeDirection((string) $request->query->get('direction', 'desc')),
        ];

        $paginator = new Paginator($this->buildRegistryQuery($entityManager, $registry, $filters))
            ->paginate(max(1, $request->query->getInt('page', 1)));

        return $this->render('admin/registry/index.html.twig', [
            'registry' => $registry,
            'paginator' => $paginator,
            'filters' => $filters,
            'rows' => $this->buildRegistryRows($paginator->getResults(), $registry),
            'indexRoute' => 'admin_health_registry',
            'newRoute' => 'admin_health_registry_new',
            'showRoute' => 'admin_health_registry_show',
            'editRoute' => 'admin_health_registry_edit',
            'inactivateRoute' => 'admin_health_registry_inactivate',
            'hubRoute' => 'admin_health_hub',
        ]);
    }

    #[Route('/health/{slug}/new', name: 'admin_health_registry_new', methods: ['GET', 'POST'])]
    public function healthNew(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
    ): Response {
        $this->assertModuleAccess('health');
        $registry = $this->findHealthRegistry($slug);
        $record = $this->instantiateRegistryEntity($registry);

        return $this->handleRegistryForm($request, $entityManager, $registry, $record, true, 'admin_health_registry', 'admin_health_registry_inactivate');
    }

    #[Route('/health/{slug}/{id}', name: 'admin_health_registry_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function healthShow(EntityManagerInterface $entityManager, string $slug, int $id): Response
    {
        $this->assertModuleAccess('health');

        return $this->renderRegistryDetails($entityManager, $this->findHealthRegistry($slug), $id, 'admin_health_registry', 'admin_health_registry_edit');
    }

    #[Route('/health/{slug}/{id}/edit', name: 'admin_health_registry_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    public function healthEdit(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
        int $id,
    ): Response {
        $this->assertModuleAccess('health');
        $registry = $this->findHealthRegistry($slug);
        $record = $this->findRegistryEntity($entityManager, $registry, $id);

        return $this->handleRegistryForm($request, $entityManager, $registry, $record, false, 'admin_health_registry', 'admin_health_registry_inactivate');
    }

    #[Route('/health/{slug}/{id}/inactivate', name: 'admin_health_registry_inactivate', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function healthInactivate(
        Request $request,
        EntityManagerInterface $entityManager,
        string $slug,
        int $id,
    ): Response {
        $this->assertModuleAccess('health');
        $registry = $this->findHealthRegistry($slug);
        $record = $this->findRegistryEntity($entityManager, $registry, $id);

        /** @var string|null $token */
        $token = $request->getPayload()->get('token');

        if ($this->isCsrfTokenValid('education_inactivate_'.$record->getId(), $token)) {
            $record->setIsActive(false);
            $record->touch();
            $entityManager->flush();
            $this->addFlash('success', 'Registro inativado com sucesso.');
        }

        return $this->redirectToRoute('admin_health_registry', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array<int, array<string, mixed>> $registries
     */
    private function renderHub(
        string $title,
        string $description,
        string $eyebrow,
        string $routeName,
        array $registries,
    ): Response {
        return $this->render('admin/catalog/hub.html.twig', [
            'title' => $title,
            'description' => $description,
            'eyebrow' => $eyebrow,
            'routeName' => $routeName,
            'registries' => $registries,
        ]);
    }

    /**
     * @param array<string, mixed> $resource
     */
    private function renderResource(
        array $resource,
        string $hubTitle,
        string $hubRoute,
    ): Response {
        return $this->render('admin/catalog/resource.html.twig', [
            'resource' => $resource,
            'hubTitle' => $hubTitle,
            'hubRoute' => $hubRoute,
        ]);
    }

    /**
     * @param array<string, mixed> $registry
     */
    private function renderRegistryDetails(EntityManagerInterface $entityManager, array $registry, int $id, string $indexRoute, string $editRoute): Response
    {
        $record = $this->findRegistryEntity($entityManager, $registry, $id);
        $fields = [];
        foreach ($registry['fields'] as $field) {
            $type = $field['type'] ?? 'text';
            if ('password' === $type) {
                continue;
            }

            $value = 'isActive' === $field['property'] ? $record->isActive() : $this->readEntityPath($record, $field['property']);
            if ('entity' === $type && null !== $value) {
                $value = $this->readEntityPath($value, $field['choice_label'] ?? 'id');
            } elseif ('roles' === $type) {
                $labels = array_flip($field['choices'] ?? []);
                $value = implode(', ', array_map(static fn (string $role): string => $labels[$role] ?? $role, $value));
            } elseif ('datetime' === $type && $value instanceof \DateTimeInterface) {
                $value = $value->format('d/m/Y H:i');
            }

            $fields[] = ['label' => $field['label'], 'value' => $this->formatEntityValue($value)];
        }

        return $this->render('admin/registry/show.html.twig', [
            'registry' => $registry,
            'record' => $record,
            'fields' => $fields,
            'indexRoute' => $indexRoute,
            'editRoute' => $editRoute,
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }

    /**
     * @param array<string, mixed> $registry
     */
    private function handleRegistryForm(
        Request $request,
        EntityManagerInterface $entityManager,
        array $registry,
        AbstractEducationEntity $record,
        bool $isNew,
        string $indexRoute,
        string $inactivateRoute,
        string $inactivateTokenPrefix = 'education_inactivate',
    ): Response {
        $wasActive = $record->isActive();
        $previousRoles = $record instanceof User ? $record->getRoles() : [];

        if (!$isNew && $record instanceof Supervisor && null !== $record->getUser()) {
            $record->setUsername((string) $record->getUser()->getUsername());
            $record->setEmail((string) $record->getUser()->getEmail());
        }

        $form = $this->createForm(EducationEntityType::class, $record, [
            'registry' => $registry,
        ]);
        $form->handleRequest($request);

        if ($record instanceof User && $form->isSubmitted()) {
            $actor = $this->getUser();
            $this->accountLifecycle->validateUserForm(
                $record,
                $isNew,
                $wasActive,
                $previousRoles,
                $actor instanceof User ? $actor : null,
                $form,
            );
        }

        if ($record instanceof Driver && $form->isSubmitted()) {
            $plainPassword = trim((string) $record->getPlainPassword());
            if ('' !== $plainPassword && mb_strlen($plainPassword) < 8) {
                $form->get('plainPassword')->addError(new FormError('A senha do motorista deve ter pelo menos 8 caracteres.'));
            }

            $username = trim((string) $record->getUsername());
            if ('' !== $username && (mb_strlen($username) < 3 || mb_strlen($username) > 80)) {
                $form->get('username')->addError(new FormError('O nome de usuario deve ter entre 3 e 80 caracteres.'));
            }

            if (null === $record->getOrganization()) {
                $form->get('organization')->addError(new FormError('Selecione a organização administrativa do motorista.'));
            }
            if (null === $record->getAdministrativeModule()) {
                $form->get('administrativeModule')->addError(new FormError('Selecione o módulo administrativo.'));
            }
            $actor = $this->getUser();
            if ($isNew
                && null !== $record->getOrganization()
                && null !== $record->getAdministrativeModule()
                && (!$actor instanceof User
                    || !$this->grants->isGranted(
                        $actor,
                        $record->getOrganization(),
                        'driver_create',
                        $record->getAdministrativeModule(),
                        'driver',
                    ))
            ) {
                $form->get('organization')->addError(new FormError('Seu usuário não possui concessão ativa para cadastrar motoristas neste módulo e organização.'));
            }
        }

        if ($record instanceof Supervisor && $form->isSubmitted()) {
            $this->accountLifecycle->validateSupervisorForm($record, $form);
            $plainPassword = trim((string) $record->getPlainPassword());

            if ($isNew && '' === $plainPassword) {
                $form->get('plainPassword')->addError(new FormError('Informe uma senha de acesso para o supervisor.'));
            } elseif ('' !== $plainPassword && mb_strlen($plainPassword) < 8) {
                $form->get('plainPassword')->addError(new FormError('A senha do supervisor deve ter pelo menos 8 caracteres.'));
            }

            foreach (['username' => 'Nome de usuario', 'email' => 'E-mail'] as $property => $label) {
                $value = trim((string) $record->{'get'.ucfirst($property)}());
                if ('' === $value) {
                    $form->get($property)->addError(new FormError(\sprintf('Informe %s.', mb_strtolower($label))));

                    continue;
                }

                if ('username' === $property && (mb_strlen($value) < 3 || mb_strlen($value) > 50)) {
                    $form->get($property)->addError(new FormError('O nome de usuario deve ter entre 3 e 50 caracteres.'));

                    continue;
                }

                if ('email' === $property && false === filter_var($value, \FILTER_VALIDATE_EMAIL)) {
                    $form->get($property)->addError(new FormError('Informe um e-mail valido.'));

                    continue;
                }

                $existingUser = $entityManager->getRepository(User::class)->findOneBy([$property => $value]);
                if (null !== $existingUser
                    && $existingUser->getId() !== $record->getUser()?->getId()
                ) {
                    $form->get($property)->addError(new FormError(\sprintf('Ja existe uma conta com este %s.', mb_strtolower($label))));
                }
            }
        }

        $conflictStatus = null;

        if ($form->isSubmitted() && $form->isValid()) {
            if ($record instanceof User) {
                $plainPassword = trim((string) $record->getPlainPassword());
                if ('' !== $plainPassword) {
                    $record->setPassword($this->passwordHasher->hashPassword($record, $plainPassword));
                } elseif ($isNew) {
                    throw new \LogicException('Usuario novo sem senha.');
                }
                $record->eraseCredentials();
            }

            if ($record instanceof Driver) {
                $plainPassword = trim((string) $record->getPlainPassword());
                if ('' !== $plainPassword) {
                    $record->setPasswordHash($this->passwordHasher->hashPassword($record, $plainPassword));
                }
                $record->eraseCredentials();
            }

            if ($record instanceof Supervisor) {
                $plainPassword = trim((string) $record->getPlainPassword());
                $user = $record->getUser();
                $targetRole = \is_string($registry['roleFilter'] ?? null) ? $registry['roleFilter'] : User::ROLE_SUPERVISOR;

                if ($isNew) {
                    $user = new User();
                    $user->setFullName($record->getFullName());
                    $user->setUsername($record->getUsername());
                    $user->setEmail($record->getEmail());
                    $user->setRoles([$targetRole]);
                    $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
                    $user->setIsActive('Ativo' === $record->getStatus());
                    $record->setUser($user);
                    $entityManager->persist($user);
                } elseif (null !== $user) {
                    $user->setFullName($record->getFullName());
                    $user->setUsername($record->getUsername());
                    $user->setEmail($record->getEmail());
                    $user->setIsActive('Ativo' === $record->getStatus());
                    if ('' !== $plainPassword) {
                        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
                    }
                    if (!$user->isActive()) {
                        $this->accountLifecycle->revokeActiveSessions($user);
                    }
                }

                $record->eraseCredentials();
            }

            $record->touch();

            if ($isNew) {
                $entityManager->persist($record);
            }

            if ($record instanceof User) {
                $this->accountLifecycle->syncUserLifecycle($record);
            }

            if ($record instanceof Driver) {
                $actor = $this->getUser();
                $organization = $record->getOrganization();
                if (!$actor instanceof User || null === $organization) {
                    throw new \LogicException('Motorista sem organização ou autor administrativo.');
                }
                $this->driverOrganizations->assign($record, $organization, $actor);
            }

            try {
                $entityManager->flush();

                $this->addFlash('success', $isNew ? 'Registro criado com sucesso.' : 'Registro atualizado com sucesso.');

                return $this->redirectToRoute($indexRoute, ['slug' => $registry['slug']], Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError('Ja existe um registro com estes dados unicos (CPF, nome de usuario ou e-mail).'));
                $conflictStatus = Response::HTTP_CONFLICT;
            }
        }

        $response = null !== $conflictStatus ? new Response(status: $conflictStatus) : null;

        return $this->render('admin/registry/form.html.twig', [
            'registry' => $registry,
            'record' => $record,
            'form' => $form,
            'isNew' => $isNew,
            'indexRoute' => $indexRoute,
            'inactivateRoute' => $inactivateRoute,
            'inactivateTokenPrefix' => $inactivateTokenPrefix,
        ], $response);
    }

    /**
     * @return array{string, string}
     */
    private function hubForSharedSlug(string $slug): array
    {
        if (!$this->isGranted(User::ROLE_ADMIN)) {
            return ['Painel do Gestor', 'admin_manager_hub'];
        }

        return match ($slug) {
            'monitores', 'gestores', 'usuarios-internos' => ['Gestão', 'admin_management_hub'],
            'perfis-permissoes', 'dispositivos-edge' => ['Configurações', 'admin_settings_hub'],
            default => ['Operacional', 'admin_operations_hub'],
        };
    }

    private function assertOperationsAccess(string $slug): void
    {
        if ($this->isGranted(User::ROLE_ADMIN)) {
            return;
        }

        if ($this->isGranted(User::ROLE_MANAGER) && \in_array($slug, self::MANAGER_ALLOWED_SLUGS, true)) {
            return;
        }

        throw $this->createAccessDeniedException('Perfil sem permissao para acessar este cadastro operacional.');
    }

    private function assertModuleAccess(string $module): void
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$this->moduleAccess->hasModuleAccess($user, $module)) {
            throw $this->createAccessDeniedException('Perfil sem permissao para acessar este modulo.');
        }
    }

    private function findEducationRegistry(string $slug): array
    {
        try {
            return $this->catalog->educationRegistry($slug);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException(\sprintf('Cadastro "%s" nao encontrado.', $slug));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function findHealthRegistry(string $slug): array
    {
        try {
            return $this->catalog->healthRegistry($slug);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException(\sprintf('Cadastro "%s" nao encontrado.', $slug));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function findSharedRegistry(string $slug): array
    {
        try {
            return $this->catalog->sharedRegistry($slug);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException(\sprintf('Cadastro "%s" nao encontrado.', $slug));
        }
    }

    private function instantiateRegistryEntity(array $registry): AbstractEducationEntity
    {
        /** @var class-string<AbstractEducationEntity>|null $class */
        $class = $registry['entity'] ?? null;

        if (null === $class) {
            throw $this->createNotFoundException('Este cadastro ainda nao esta disponivel.');
        }
        if (!is_a($class, AbstractEducationEntity::class, true)) {
            throw new \LogicException('Cadastro de educacao sem entidade configurada.');
        }

        return new $class();
    }

    private function findRegistryEntity(EntityManagerInterface $entityManager, array $registry, int $id): AbstractEducationEntity
    {
        /** @var class-string<AbstractEducationEntity>|null $class */
        $class = $registry['entity'] ?? null;
        if (null === $class) {
            throw $this->createNotFoundException('Este cadastro ainda nao esta disponivel.');
        }
        $record = $entityManager->find($class, $id);

        $roleFilter = $registry['roleFilter'] ?? null;
        if ($record instanceof Supervisor && \is_string($roleFilter)
            && !\in_array($roleFilter, $record->getUser()?->getRoles() ?? [], true)) {
            throw $this->createNotFoundException('Registro de educacao nao encontrado.');
        }

        if (!$record instanceof AbstractEducationEntity) {
            throw $this->createNotFoundException('Registro de educacao nao encontrado.');
        }

        return $record;
    }

    /**
     * @param array<string, mixed>  $registry
     * @param array<string, string> $filters
     */
    private function buildRegistryQuery(EntityManagerInterface $entityManager, array $registry, array $filters): QueryBuilder
    {
        /** @var class-string<object> $class */
        $class = $registry['entity'];
        $repository = $entityManager->getRepository($class);

        if (!method_exists($repository, 'createQueryBuilder')) {
            throw new \LogicException('Repositorio sem suporte a QueryBuilder para cadastro de educacao.');
        }

        /** @var QueryBuilder $qb */
        $qb = $repository->createQueryBuilder('item');
        $joins = [];

        if ('inactive' === $filters['status']) {
            $qb->andWhere('item.isActive = :isActive')->setParameter('isActive', false);
        } elseif ('all' !== $filters['status']) {
            $qb->andWhere('item.isActive = :isActive')->setParameter('isActive', true);
        }

        if (\is_string($registry['roleFilter'] ?? null) && Supervisor::class === $class) {
            $roleFilter = $registry['roleFilter'];
            $matchingUserIds = [];
            foreach ($entityManager->getRepository(User::class)->findAll() as $candidateUser) {
                if (\in_array($roleFilter, $candidateUser->getRoles(), true) && null !== $candidateUser->getId()) {
                    $matchingUserIds[] = $candidateUser->getId();
                }
            }
            $qb->andWhere('IDENTITY(item.user) IN (:roleUserIds)')
                ->setParameter('roleUserIds', [] !== $matchingUserIds ? $matchingUserIds : [0]);
        }

        /** @var array<int, string> $searchFields */
        $searchFields = $registry['search'] ?? [];
        foreach ($this->extractSearchTerms($filters['q']) as $index => $term) {
            $parameter = 'term_'.$index;
            $orExpressions = [];

            foreach ($searchFields as $path) {
                $orExpressions[] = $this->resolveFieldExpression($qb, $joins, $path).' LIKE :'.$parameter;
            }

            if ([] !== $orExpressions) {
                $qb->andWhere($qb->expr()->orX(...$orExpressions))
                    ->setParameter($parameter, '%'.$term.'%');
            }
        }

        /** @var array<string, string> $sorts */
        $sorts = $registry['sorts'] ?? [];
        $sortPath = $sorts[$filters['sort']] ?? 'updatedAt';
        $sortField = $this->resolveFieldExpression($qb, $joins, $sortPath);

        $qb->orderBy($sortField, strtoupper($filters['direction']))
            ->addOrderBy('item.id', 'DESC');

        return $qb;
    }

    /**
     * @param iterable<int, AbstractEducationEntity> $results
     * @param array<string, mixed>                   $registry
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildRegistryRows(iterable $results, array $registry): array
    {
        /** @var array<string, string> $list */
        $list = $registry['list'] ?? [];
        $rows = [];

        foreach ($results as $entity) {
            $rows[] = [
                'id' => $entity->getId(),
                'display' => $this->formatEntityValue($this->readEntityPath($entity, $list['display'] ?? 'id')),
                'reference' => $this->formatEntityValue($this->readEntityPath($entity, $list['reference'] ?? 'id')),
                'context' => $this->formatEntityValue($this->readEntityPath($entity, $list['context'] ?? 'id')),
                'isActive' => $entity->isActive(),
                'updatedAt' => $entity->getUpdatedAt(),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, string> $joins
     */
    private function resolveFieldExpression(QueryBuilder $qb, array &$joins, string $path): string
    {
        if (!str_contains($path, '.')) {
            return 'item.'.$path;
        }

        $parts = explode('.', $path);
        $alias = 'item';
        $joinedPath = '';

        foreach (\array_slice($parts, 0, -1) as $part) {
            $joinedPath = '' === $joinedPath ? $part : $joinedPath.'.'.$part;

            if (!isset($joins[$joinedPath])) {
                $joinAlias = 'join_'.\count($joins);
                $qb->leftJoin($alias.'.'.$part, $joinAlias);
                $joins[$joinedPath] = $joinAlias;
            }

            $alias = $joins[$joinedPath];
        }

        return $alias.'.'.end($parts);
    }

    private function readEntityPath(object $entity, string $path): mixed
    {
        $value = $entity;

        foreach (explode('.', $path) as $segment) {
            if (null === $value) {
                return null;
            }

            $getter = 'get'.ucfirst($segment);
            $isser = 'is'.ucfirst($segment);

            if (method_exists($value, $getter)) {
                $value = $value->{$getter}();
                continue;
            }

            if (method_exists($value, $isser)) {
                $value = $value->{$isser}();
                continue;
            }

            return null;
        }

        return $value;
    }

    /**
     * @return string[]
     */
    private function extractSearchTerms(string $query): array
    {
        $terms = preg_split('/\s+/', trim($query));

        if (!\is_array($terms)) {
            return [];
        }

        return array_values(array_filter(array_unique($terms), static fn (string $term): bool => '' !== $term));
    }

    private function formatEntityValue(mixed $value): string
    {
        if (null === $value) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('d/m/Y');
        }

        if (\is_bool($value)) {
            return $value ? 'Sim' : 'Nao';
        }

        return trim((string) $value);
    }

    private function normalizeStatus(string $status): string
    {
        return \in_array($status, ['active', 'inactive', 'all'], true) ? $status : 'active';
    }

    private function normalizeSort(string $sort): string
    {
        return \in_array($sort, ['display', 'reference', 'context', 'createdAt', 'updatedAt'], true) ? $sort : 'updatedAt';
    }

    private function normalizeDirection(string $direction): string
    {
        return 'asc' === strtolower($direction) ? 'asc' : 'desc';
    }
}
