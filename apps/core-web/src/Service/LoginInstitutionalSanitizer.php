<?php

namespace App\Service;

/**
 * Server-side HTML allowlist sanitizer for the configurable institutional block on the login page.
 * Strips scripts, forms, inputs, iframes, styles, event handlers, and unsafe URLs.
 */
final class LoginInstitutionalSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = ['h2', 'h3', 'p', 'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'br', 'a', 'img'];

    /** @var list<string> */
    private const FORBIDDEN_PATTERNS = [
        '/<\s*(script|style|iframe|object|embed|form|input|button|select|textarea|svg)\b/i',
        '/\son[a-z]+\s*=/i',
        '/(?:href|src)\s*=\s*["\']?\s*(?:javascript|vbscript):/i',
    ];

    public function containsForbiddenMarkup(string $html): bool
    {
        foreach (self::FORBIDDEN_PATTERNS as $pattern) {
            if (1 === preg_match($pattern, $html)) {
                return true;
            }
        }

        return false;
    }

    public function sanitize(string $html): string
    {
        $trimmed = trim($html);
        if ('' === $trimmed) {
            return '';
        }

        $previousUseErrors = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->loadHTML('<?xml encoding="UTF-8"><div id="veredas-root">'.$trimmed.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        $root = $document->getElementById('veredas-root');
        if (!$root instanceof \DOMElement) {
            return '';
        }

        $this->sanitizeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    private function sanitizeChildren(\DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node instanceof \DOMText) {
                continue;
            }
            if (!$node instanceof \DOMElement) {
                $parent->removeChild($node);
                continue;
            }

            $tag = strtolower($node->tagName);
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                // Drop active/dangerous elements completely with their inner payload.
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg'], true)) {
                    $parent->removeChild($node);
                    continue;
                }
                // Unwrap benign container tags like div/span by promoting sanitized children.
                $this->sanitizeChildren($node);
                while ($node->firstChild instanceof \DOMNode) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            $this->sanitizeAttributes($node, $tag);
            $this->sanitizeChildren($node);
        }
    }

    private function sanitizeAttributes(\DOMElement $element, string $tag): void
    {
        $toRemove = [];
        foreach ($element->attributes as $attr) {
            $toRemove[] = $attr->nodeName;
        }

        $kept = [];
        if ('a' === $tag) {
            $href = trim($element->getAttribute('href'));
            if ($this->isSafeLink($href)) {
                $kept['href'] = $href;
                if (str_starts_with($href, 'https://')) {
                    $kept['target'] = '_blank';
                    $kept['rel'] = 'noopener noreferrer';
                }
            }
        } elseif ('img' === $tag) {
            $src = trim($element->getAttribute('src'));
            if ($this->isSafeImageSource($src)) {
                $kept['src'] = $src;
                $kept['alt'] = trim($element->getAttribute('alt'));
                foreach (['width', 'height'] as $dim) {
                    $val = trim($element->getAttribute($dim));
                    if (ctype_digit($val) && (int) $val > 0 && (int) $val <= 1200) {
                        $kept[$dim] = $val;
                    }
                }
            }
        }

        foreach ($toRemove as $name) {
            $element->removeAttribute($name);
        }
        if ('img' === $tag && !isset($kept['src'])) {
            $element->parentNode?->removeChild($element);

            return;
        }
        foreach ($kept as $name => $value) {
            $element->setAttribute($name, $value);
        }
    }

    private function isSafeLink(string $href): bool
    {
        if ('' === $href || preg_match('/[\x00-\x20\x7f\\\\]/', $href)) {
            return false;
        }
        if (str_starts_with($href, '/')) {
            return 1 === preg_match('#^/(?!/)[a-zA-Z0-9_./~?#=&-]*$#D', $href);
        }
        if (str_starts_with($href, 'mailto:')) {
            return false !== filter_var(substr($href, 7), FILTER_VALIDATE_EMAIL);
        }

        return str_starts_with($href, 'https://') && false !== filter_var($href, FILTER_VALIDATE_URL);
    }

    private function isSafeImageSource(string $src): bool
    {
        if (str_starts_with($src, '/images/')) {
            return 1 === preg_match('#^/images/[a-zA-Z0-9_./-]+$#D', $src) && !str_contains($src, '..');
        }

        return 1 === preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#D', $src);
    }
}
