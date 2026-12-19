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

use App\Entity\User;
use App\Repository\OrganizationRepository;
use App\Repository\UserRepository;
use App\Service\AuthorizationGrantManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class OrganizationAuthorizationController extends AbstractController
{
    #[Route('/api/v1/backend/organizations/{organizationId}/grants', name: 'api_backend_organization_grants', methods: ['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function grants(
        int $organizationId,
        OrganizationRepository $organizations,
        UserRepository $users,
        AuthorizationGrantManager $manager,
    ): JsonResponse {
        $organization = $organizations->requireActive($organizationId);
        $subject = $users->findOneByUsername((string) $this->getUser()?->getUserIdentifier());
        if (null === $subject) {
            throw $this->createAccessDeniedException();
        }

        return $this->json(array_map(
            static fn ($grant): array => [
                'id' => $grant->getId(),
                'action' => $grant->getAction(),
                'module' => $grant->getModule(),
                'resource' => $grant->getResource(),
                'organizationId' => $grant->getOrganization()->getId(),
            ],
            $manager->activeGrants($subject, $organization),
        ));
    }
}
