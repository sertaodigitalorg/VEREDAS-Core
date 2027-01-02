<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PublicContentRevision;

final class ErrorPagePublicContent
{
    public const PAGE = 'error_pages';
    public const LOCALE = 'pt_BR';

    public const DEFAULT_PRIMARY_COLOR = '#1e3a8a';
    public const DEFAULT_ACCENT_COLOR = '#0f766e';
    public const MIN_CONTRAST_RATIO = 4.5;

    /**
     * @var array<string, array{label: string, max: int, default: string, required: bool}>
     */
    public const FIELDS = [
        'enabled' => ['label' => 'Ativar personalização municipal', 'max' => 1, 'default' => '0', 'required' => false],
        'institution_name' => ['label' => 'Nome institucional', 'max' => 140, 'default' => 'VEREDAS', 'required' => true],
        'logo_url' => ['label' => 'URL do brasão ou logo institucional', 'max' => 500, 'default' => '', 'required' => false],
        'illustration_url' => ['label' => 'URL de imagem ou ilustração complementar', 'max' => 500, 'default' => '', 'required' => false],
        'primary_color' => ['label' => 'Cor primária institucional', 'max' => 7, 'default' => self::DEFAULT_PRIMARY_COLOR, 'required' => true],
        'accent_color' => ['label' => 'Cor de destaque', 'max' => 7, 'default' => self::DEFAULT_ACCENT_COLOR, 'required' => true],
        'support_contact' => ['label' => 'Contato de suporte institucional', 'max' => 180, 'default' => '', 'required' => false],
        'support_url' => ['label' => 'Link de atendimento ou ouvidoria', 'max' => 500, 'default' => '', 'required' => false],
        'custom_link_label' => ['label' => 'Texto do link institucional adicional', 'max' => 80, 'default' => '', 'required' => false],
        'custom_link_url' => ['label' => 'URL do link institucional adicional', 'max' => 500, 'default' => '', 'required' => false],
        'title_403' => ['label' => 'Título da página 403', 'max' => 120, 'default' => 'Acesso não autorizado', 'required' => true],
        'message_403' => ['label' => 'Mensagem da página 403', 'max' => 600, 'default' => 'Sua conta não possui permissão para acessar este recurso. Caso precise de liberação, entre em contato com a administração municipal.', 'required' => true],
        'title_404' => ['label' => 'Título da página 404', 'max' => 120, 'default' => 'Página não encontrada', 'required' => true],
        'message_404' => ['label' => 'Mensagem da página 404', 'max' => 600, 'default' => 'O endereço informado não existe, foi movido ou está temporariamente indisponível. Utilize os atalhos abaixo para continuar navegando no VEREDAS.', 'required' => true],
        'title_500' => ['label' => 'Título da página 500', 'max' => 120, 'default' => 'Instabilidade temporária no serviço', 'required' => true],
        'message_500' => ['label' => 'Mensagem da página 500', 'max' => 600, 'default' => 'Ocorreu uma falha inesperada ao processar sua solicitação. Nossa equipe técnica já pode investigar o ocorrido; tente novamente em alguns instantes.', 'required' => true],
        'title_generic' => ['label' => 'Título para outros erros HTTP', 'max' => 120, 'default' => 'Não foi possível concluir a solicitação', 'required' => true],
        'message_generic' => ['label' => 'Mensagem para outros erros HTTP', 'max' => 600, 'default' => 'Não conseguimos atender esta requisição no momento. Retorne à página inicial ou tente novamente em instantes.', 'required' => true],
    ];

    public function __construct(
        private readonly PublicContentStore $store,
        private readonly ?InstitutionalConfigurationManager $institutionalConfig = null,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        $defaults = [];
        foreach (self::FIELDS as $key => $field) {
            $defaults[$key] = $field['default'];
        }

        return $defaults;
    }

    /**
     * @return array<string, string>
     */
    public function resolve(string $locale = self::LOCALE): array
    {
        $defaults = $this->defaultsWithInstitutionalIdentity();

        try {
            $stored = $this->store->resolve(self::PAGE, $locale, $defaults);
        } catch (\Throwable) {
            return $defaults;
        }

        return $this->sanitizeStoredValues($stored, $defaults);
    }

    /**
     * @param array<string, string>|null $previewOverride
     *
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
    public function resolveForStatus(int $statusCode, string $locale = self::LOCALE, ?array $previewOverride = null): array
    {
        $normalizedLocale = $this->normalizeLocale($locale);
        $defaults = self::defaults();

        try {
            $institutionalDefaults = $this->defaultsWithInstitutionalIdentity();
            $raw = null !== $previewOverride
                ? $this->sanitizeStoredValues($previewOverride, $institutionalDefaults)
                : $this->resolve($normalizedLocale);
        } catch (\Throwable) {
            return self::hardcodedFallback($statusCode, $normalizedLocale);
        }

        $customized = '1' === ($raw['enabled'] ?? '0');
        $effective = $customized ? $raw : $defaults;

        if (!$customized) {
            $effective['institution_name'] = $institutionalDefaults['institution_name'];
            $effective['support_contact'] = $institutionalDefaults['support_contact'];
        }

        $suffix = match ($statusCode) {
            403 => '403',
            404 => '404',
            500 => '500',
            default => 'generic',
        };

        return [
            'status_code' => $statusCode > 0 ? $statusCode : 500,
            'code_label' => match ($statusCode) {
                403 => 'Erro 403 · Acesso negado',
                404 => 'Erro 404 · Não encontrado',
                500 => 'Erro 500 · Falha interna',
                default => sprintf('Erro HTTP %d', $statusCode > 0 ? $statusCode : 500),
            },
            'customized' => $customized,
            'institution_name' => $effective['institution_name'] !== '' ? $effective['institution_name'] : 'VEREDAS',
            'logo_url' => $customized ? $effective['logo_url'] : '',
            'illustration_url' => $customized ? $effective['illustration_url'] : '',
            'primary_color' => $customized ? $effective['primary_color'] : self::DEFAULT_PRIMARY_COLOR,
            'accent_color' => $customized ? $effective['accent_color'] : self::DEFAULT_ACCENT_COLOR,
            'title' => $effective['title_'.$suffix] !== '' ? $effective['title_'.$suffix] : $defaults['title_'.$suffix],
            'message' => $effective['message_'.$suffix] !== '' ? $effective['message_'.$suffix] : $defaults['message_'.$suffix],
            'support_contact' => $effective['support_contact'],
            'support_url' => $customized ? $effective['support_url'] : '',
            'custom_link_label' => $customized ? $effective['custom_link_label'] : '',
            'custom_link_url' => $customized ? $effective['custom_link_url'] : '',
            'locale' => $normalizedLocale,
        ];
    }

    /**
     * Ultra-safe fallback used when Twig rendering or services fail completely.
     *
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
    public static function hardcodedFallback(int $statusCode, string $locale = self::LOCALE): array
    {
        $defaults = self::defaults();
        $suffix = match ($statusCode) {
            403 => '403',
            404 => '404',
            500 => '500',
            default => 'generic',
        };

        return [
            'status_code' => $statusCode > 0 ? $statusCode : 500,
            'code_label' => match ($statusCode) {
                403 => 'Erro 403 · Acesso negado',
                404 => 'Erro 404 · Não encontrado',
                500 => 'Erro 500 · Falha interna',
                default => sprintf('Erro HTTP %d', $statusCode > 0 ? $statusCode : 500),
            },
            'customized' => false,
            'institution_name' => 'VEREDAS',
            'logo_url' => '',
            'illustration_url' => '',
            'primary_color' => self::DEFAULT_PRIMARY_COLOR,
            'accent_color' => self::DEFAULT_ACCENT_COLOR,
            'title' => $defaults['title_'.$suffix],
            'message' => $defaults['message_'.$suffix],
            'support_contact' => '',
            'support_url' => '',
            'custom_link_label' => '',
            'custom_link_url' => '',
            'locale' => preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/', $locale) ? $locale : self::LOCALE,
        ];
    }

    /**
     * @param array<string, mixed> $submitted
     *
     * @return array{values: array<string, string>, errors: array<string, string>}
     */
    public function validate(array $submitted): array
    {
        $values = [];
        $errors = [];

        foreach (self::FIELDS as $key => $field) {
            if ('enabled' === $key) {
                $values['enabled'] = '1' === (string) ($submitted['enabled'] ?? '0') ? '1' : '0';
                continue;
            }

            $raw = $submitted[$key] ?? '';
            if (!\is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
                $values[$key] = '';
                $errors[$key] = sprintf('Informe %s com texto UTF-8 válido.', mb_strtolower($field['label']));
                continue;
            }

            $value = trim($raw);
            $values[$key] = $value;

            if ($field['required'] && '' === $value) {
                $errors[$key] = sprintf('Informe %s.', mb_strtolower($field['label']));
                continue;
            }

            if ('' === $value) {
                continue;
            }

            if (mb_strlen($value) > $field['max'] || 1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                $errors[$key] = sprintf('Informe %s com até %d caracteres válidos.', mb_strtolower($field['label']), $field['max']);
                continue;
            }

            if (\in_array($key, ['primary_color', 'accent_color'], true)) {
                if (!self::isValidHexColor($value)) {
                    $errors[$key] = 'Use uma cor hexadecimal válida no formato #RRGGBB (ex.: #1e3a8a).';
                } elseif (self::contrastRatioWithWhite($value) < self::MIN_CONTRAST_RATIO) {
                    $errors[$key] = 'Escolha uma cor com contraste mínimo WCAG AA (4,5:1) sobre texto branco.';
                }
            }

            if (\in_array($key, ['logo_url', 'illustration_url', 'custom_link_url'], true) && !self::isSafeUrl($value, false)) {
                $errors[$key] = 'Use uma URL relativa iniciada por "/" ou um endereço seguro "https://".';
            }

            if ('support_url' === $key && !self::isSafeUrl($value, true)) {
                $errors[$key] = 'Use uma URL relativa ("/"), "https://" ou "mailto:".';
            }
        }

        $hasCustomLabel = '' !== ($values['custom_link_label'] ?? '');
        $hasCustomUrl = '' !== ($values['custom_link_url'] ?? '');
        if ($hasCustomLabel xor $hasCustomUrl) {
            if (!$hasCustomLabel) {
                $errors['custom_link_label'] = 'Informe o texto do link institucional adicional.';
            }
            if (!$hasCustomUrl) {
                $errors['custom_link_url'] = 'Informe a URL do link institucional adicional.';
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * @return list<PublicContentRevision>
     */
    public function history(): array
    {
        return $this->store->history(self::PAGE, self::LOCALE);
    }

    /**
     * @param array<string, string>|null $content
     */
    public function record(?array $content, string $author): void
    {
        $this->store->record(self::PAGE, self::LOCALE, $content, $author);
    }

    public static function isValidHexColor(string $color): bool
    {
        return 1 === preg_match('/^#[0-9a-fA-F]{6}$/', $color);
    }

    public static function isSafeUrl(string $url, bool $allowMailto = false): bool
    {
        if ('' === $url || 1 === preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
            return false;
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return true;
        }

        if ($allowMailto && str_starts_with(mb_strtolower($url), 'mailto:')) {
            $email = substr($url, 7);

            return false !== filter_var($email, \FILTER_VALIDATE_EMAIL);
        }

        if (str_starts_with(mb_strtolower($url), 'https://')) {
            return false !== filter_var($url, \FILTER_VALIDATE_URL);
        }

        return false;
    }

    public static function contrastRatioWithWhite(string $hexColor): float
    {
        if (!self::isValidHexColor($hexColor)) {
            return 0.0;
        }

        $r = hexdec(substr($hexColor, 1, 2)) / 255;
        $g = hexdec(substr($hexColor, 3, 2)) / 255;
        $b = hexdec(substr($hexColor, 5, 2)) / 255;

        $linear = static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $luminance = 0.2126 * $linear($r) + 0.7152 * $linear($g) + 0.0722 * $linear($b);

        return (1.0 + 0.05) / ($luminance + 0.05);
    }

    /**
     * @return array<string, string>
     */
    private function defaultsWithInstitutionalIdentity(): array
    {
        $defaults = self::defaults();

        if (null === $this->institutionalConfig) {
            return $defaults;
        }

        try {
            $config = $this->institutionalConfig->getOrDefault();
            $municipality = trim($config->getMunicipalityName());
            if ('' !== $municipality) {
                $stateCode = trim($config->getStateCode());
                $defaults['institution_name'] = '' !== $stateCode
                    ? sprintf('%s (%s)', $municipality, $stateCode)
                    : $municipality;
            }

            $contactParts = array_values(array_filter([
                $config->getSupportEmail(),
                $config->getSupportPhone(),
            ], static fn (?string $item): bool => null !== $item && '' !== trim($item)));

            if ([] !== $contactParts) {
                $defaults['support_contact'] = implode(' · ', $contactParts);
            }
        } catch (\Throwable) {
            // Mantém o padrão VEREDAS quando a configuração institucional não estiver acessível.
        }

        return $defaults;
    }

    /**
     * @param array<string, mixed>  $stored
     * @param array<string, string> $defaults
     *
     * @return array<string, string>
     */
    private function sanitizeStoredValues(array $stored, array $defaults): array
    {
        $result = $defaults;

        foreach (self::FIELDS as $key => $field) {
            if (!\array_key_exists($key, $stored) || !\is_string($stored[$key])) {
                continue;
            }

            $value = trim($stored[$key]);
            if ('enabled' === $key) {
                $result['enabled'] = '1' === $value ? '1' : '0';
                continue;
            }

            if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $field['max'] || 1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                continue;
            }

            if (\in_array($key, ['primary_color', 'accent_color'], true)) {
                if (self::isValidHexColor($value) && self::contrastRatioWithWhite($value) >= self::MIN_CONTRAST_RATIO) {
                    $result[$key] = mb_strtolower($value);
                }
                continue;
            }

            if (\in_array($key, ['logo_url', 'illustration_url', 'custom_link_url'], true)) {
                $result[$key] = '' !== $value && self::isSafeUrl($value, false) ? $value : '';
                continue;
            }

            if ('support_url' === $key) {
                $result[$key] = '' !== $value && self::isSafeUrl($value, true) ? $value : '';
                continue;
            }

            if ('' === $value && $field['required']) {
                continue;
            }

            $result[$key] = $value;
        }

        if ('' === $result['custom_link_label'] || '' === $result['custom_link_url']) {
            $result['custom_link_label'] = '';
            $result['custom_link_url'] = '';
        }

        return $result;
    }

    private function normalizeLocale(string $locale): string
    {
        return 1 === preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/', $locale) ? $locale : self::LOCALE;
    }
}
