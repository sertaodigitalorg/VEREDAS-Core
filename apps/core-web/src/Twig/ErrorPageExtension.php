<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\ErrorPagePublicContent;
use Twig\Attribute\AsTwigFunction;

final class ErrorPageExtension
{
    public function __construct(
        private readonly ErrorPagePublicContent $errorPageContent,
    ) {
    }

    /**
     * @return array{
     *     status_code: int,
     *     code_label: string,
     *     customized: bool,
     *     institution_name: string,
     *     logo_url: string,
     *     illustration_url: string,
     *     primary_color: string,
     *     accent_color: string,
     *     title: string,
     *     message: string,
     *     support_contact: string,
     *     support_url: string,
     *     custom_link_label: string,
     *     custom_link_url: string,
     *     locale: string
     * }
     */
    #[AsTwigFunction('veredas_error_page')]
    public function resolveErrorPage(int $statusCode, ?string $locale = null): array
    {
        $resolvedLocale = $locale ?: ErrorPagePublicContent::LOCALE;

        try {
            return $this->errorPageContent->resolveForStatus($statusCode, $resolvedLocale);
        } catch (\Throwable) {
            return ErrorPagePublicContent::hardcodedFallback($statusCode, $resolvedLocale);
        }
    }
}
