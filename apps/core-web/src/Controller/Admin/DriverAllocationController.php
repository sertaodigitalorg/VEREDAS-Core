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

use App\Entity\Operations\DriverAllocation;
use App\Entity\User;
use App\Repository\DriverAllocationRepository;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverAllocationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/driver-allocations')]
#[IsGranted(User::ROLE_ADMIN)]
final class DriverAllocationController extends AbstractController
{
    #[Route('/{allocationId}/{decision}', name: 'api_admin_driver_allocation_decide', requirements: [
        'allocationId' => '[1-9][0-9]*', 'decision' => 'approve|reject|revoke',
    ], methods: ['POST'])]
    public function decide(
        int $allocationId,
        string $decision,
        DriverAllocationManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $actor = $this->getUser();
        if (!$actor instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $allocation = $entityManager->find(DriverAllocation::class, $allocationId);
        if (null === $allocation) {
            throw $this->createNotFoundException();
        }
        try {
            match ($decision) {
                'approve' => $manager->approve($allocation, $actor),
                'reject' => $manager->reject($allocation, $actor),
                'revoke' => $manager->revoke($allocation, $actor),
                default => throw new \DomainException('Decisão inválida.'),
            };
        } catch (\DomainException $exception) {
            return $this->json(['message' => $exception->getMessage()], 409);
        }

        return $this->json([
            'id' => $allocation->getId(),
            'status' => $allocation->getStatus(),
            'revokedAt' => $allocation->getRevokedAt()?->format(\DATE_ATOM),
        ]);
    }

    #[Route('', name: 'api_admin_driver_allocation_list', methods: ['GET'])]
    public function index(
        DriverAllocationRepository $allocations,
        AuthorizationGrantManager $grants,
    ): JsonResponse {
        $actor = $this->getUser();
        if (!$actor instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $visible = [];
        foreach ($grants->activeGrants($actor) as $grant) {
            if (!\in_array($grant->getAction(), [
                'driver_allocation_request',
                'driver_allocation_approve',
                'driver_allocation_revoke',
            ], true)) {
                continue;
            }
            foreach ($allocations->findVisibleFor($grant->getOrganization()) as $allocation) {
                $visible[$allocation->getId()] = $allocation;
            }
        }

        return $this->json(array_map(
            static fn (DriverAllocation $allocation): array => [
                'id' => $allocation->getId(),
                'status' => $allocation->getStatus(),
                'driverId' => $allocation->getDriver()->getId(),
                'sourceOrganizationId' => $allocation->getSourceOrganization()->getId(),
                'destinationOrganizationId' => $allocation->getDestinationOrganization()->getId(),
                'startsAt' => $allocation->getStartsAt()->format(\DATE_ATOM),
                'endsAt' => $allocation->getEndsAt()->format(\DATE_ATOM),
            ],
            array_values($visible),
        ));
    }
}
