<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Revokes an existing web/remember-me session immediately when an account is inactivated.
 */
final readonly class ActiveSessionGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Runs right after Symfony's FirewallListener (priority 8)
            KernelEvents::REQUEST => ['onKernelRequest', 7],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $token = $this->tokenStorage->getToken();
        $user = $token?->getUser();
        if (!$user instanceof User || $user->isActive()) {
            return;
        }

        $this->tokenStorage->setToken(null);

        $request = $event->getRequest();
        if ($request->hasSession() && $request->getSession()->isStarted()) {
            $request->getSession()->invalidate();
        }

        if (str_starts_with($request->getPathInfo(), '/api/')) {
            $event->setResponse(new JsonResponse(
                ['error' => 'Conta inativa. Sessao encerrada.'],
                Response::HTTP_UNAUTHORIZED,
            ));

            return;
        }

        $locale = $request->getLocale() ?: 'pt_BR';
        $event->setResponse(new RedirectResponse(
            $this->urlGenerator->generate('security_login', ['_locale' => $locale]),
            Response::HTTP_SEE_OTHER,
        ));
    }
}
