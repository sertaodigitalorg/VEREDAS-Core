<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds baseline HTTP security headers across public, admin, and API responses.
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    /**
     * AssetMapper turns CSS imports in the JS entrypoints into data:
     * JavaScript modules. Without data: in script-src, the browser blocks
     * those modules, the whole app/admin module graph fails to link, and
     * Bootstrap's dropdown data-api is never registered.
     */
    public const CONTENT_SECURITY_POLICY = "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; img-src 'self' data:; font-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline' data:; manifest-src 'self'";

    public const PERMISSIONS_POLICY = 'camera=(self), geolocation=(self), microphone=()';

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $path = $event->getRequest()->getPathInfo();
        if (str_starts_with($path, '/_profiler') || str_starts_with($path, '/_wdt')) {
            return;
        }

        $headers = $event->getResponse()->headers;

        if (!$headers->has('X-Content-Type-Options')) {
            $headers->set('X-Content-Type-Options', 'nosniff');
        }

        if (!$headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'DENY');
        }

        if (!$headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if (!$headers->has('Permissions-Policy')) {
            $headers->set('Permissions-Policy', self::PERMISSIONS_POLICY);
        }

        if (!$headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', self::CONTENT_SECURITY_POLICY);
        }
    }
}
