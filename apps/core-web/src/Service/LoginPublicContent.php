<?php

namespace App\Service;

/**
 * Resolves and formats configurable institutional branding and side content for the public login page.
 */
final class LoginPublicContent
{
    public const PAGE = 'public_login';
    public const LOCALE = 'pt_BR';

    public const LOGO_DEFAULT = 'default';
    public const LOGO_MUNICIPAL = 'municipal';

    public const DEFAULT_SIDE_HTML = <<<'HTML'
<h2>Bem-vindo ao VEREDAS</h2>
<p>Plataforma municipal integrada para operação administrativa, educação, saúde e acompanhamento da frota pública.</p>
<ul>
  <li>Acesse com sua conta institucional autorizada pela administração.</li>
  <li>Em caso de dúvida ou bloqueio de acesso, procure o suporte técnico da prefeitura.</li>
</ul>
HTML;

    public function __construct(
        private readonly PublicContentStore $store,
        private readonly LoginInstitutionalSanitizer $sanitizer,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function resolve(string $locale): array
    {
        $resolved = $this->store->resolve(self::PAGE, $locale, [
            'logoMode' => self::LOGO_DEFAULT,
            'image' => '',
            'imageAlt' => 'Logo VEREDAS',
            'showSideBlock' => '1',
            'sideTitle' => 'Portal institucional',
            'sideHtml' => self::DEFAULT_SIDE_HTML,
        ]);

        if (self::LOGO_MUNICIPAL !== $resolved['logoMode'] || '' === $resolved['image']) {
            $resolved['logoMode'] = self::LOGO_DEFAULT;
        }
        $resolved['sideHtml'] = $this->sanitizer->sanitize($resolved['sideHtml']);

        return $resolved;
    }
}
