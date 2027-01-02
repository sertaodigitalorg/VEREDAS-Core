<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Service;

use App\Entity\User;
use App\Repository\AuthorizationGrantRepository;

/**
 * Resolves the administrative modules a user may access.
 *
 * Administrators may access every module. Any other user needs an active,
 * non-revoked exact grant with action "module_access", resource "module",
 * the module code ("health" or "education") and an active organization.
 * Grants are evaluated individually and are never combined to widen access.
 */
final class ModuleAccessResolver
{
    public const ACTION = 'module_access';
    public const RESOURCE = 'module';

    /**
     * @var array<string, array{label: string, route: string, icon: string}>
     */
    private const MODULES = [
        'education' => [
            'label' => 'Educação',
            'route' => 'admin_education_hub',
            'icon' => 'tabler:school',
        ],
        'health' => [
            'label' => 'Saúde',
            'route' => 'admin_health_hub',
            'icon' => 'tabler:stethoscope',
        ],
    ];

    public function __construct(
        private readonly AuthorizationGrantRepository $grants,
    ) {
    }

    /**
     * @return list<array{code: string, label: string, route: string, icon: string}>
     */
    public function authorizedModules(?User $user): array
    {
        if (null === $user) {
            return [];
        }

        if (\in_array(User::ROLE_ADMIN, $user->getRoles(), true)) {
            $authorized = array_keys(self::MODULES);
        } else {
            $authorized = [];
            foreach ($this->grants->findActiveForSubject($user) as $grant) {
                $module = $grant->getModule();
                if (!isset(self::MODULES[$module])) {
                    continue;
                }
                if (self::ACTION !== $grant->getAction() || self::RESOURCE !== $grant->getResource()) {
                    continue;
                }
                if (!$grant->getOrganization()->isActive()) {
                    continue;
                }
                $authorized[$module] = $module;
            }
            $authorized = array_values($authorized);
        }

        $modules = [];
        foreach (self::MODULES as $code => $module) {
            if (\in_array($code, $authorized, true)) {
                $modules[] = ['code' => $code] + $module;
            }
        }

        return $modules;
    }

    public function hasModuleAccess(?User $user, string $module): bool
    {
        foreach ($this->authorizedModules($user) as $authorizedModule) {
            if ($module === $authorizedModule['code']) {
                return true;
            }
        }

        return false;
    }
}
