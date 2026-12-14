<?php

namespace App\Tests\Service;

use App\Service\LoginInstitutionalSanitizer;
use PHPUnit\Framework\TestCase;

final class LoginInstitutionalSanitizerTest extends TestCase
{
    public function testAllowsSafeInstitutionalMarkupAndStripsDangerousContent(): void
    {
        $sanitizer = new LoginInstitutionalSanitizer();

        self::assertTrue($sanitizer->containsForbiddenMarkup('<script>alert(1)</script>'));
        self::assertTrue($sanitizer->containsForbiddenMarkup('<form action="/steal"><input type="password"></form>'));
        self::assertTrue($sanitizer->containsForbiddenMarkup('<p onclick="alert(1)">oi</p>'));
        self::assertTrue($sanitizer->containsForbiddenMarkup('<a href="javascript:alert(1)">link</a>'));
        self::assertFalse($sanitizer->containsForbiddenMarkup('<h2>Avisos</h2><p>Texto <strong>seguro</strong></p>'));

        $dirty = '<h2>Titulo</h2><script>alert(1)</script><form><input name="x"></form>'
            .'<p style="color:red" onclick="xss()">Texto <a href="https://prefeitura.example.org/ajuda" onclick="bad()">Ajuda</a>'
            .' e <a href="javascript:alert(1)">Invalido</a></p>'
            .'<img src="/images/veredas-logo.png" alt="VEREDAS" width="120" onerror="xss()">'
            .'<img src="http://evil.example.org/p.png" alt="Evil">';

        $clean = $sanitizer->sanitize($dirty);

        self::assertStringContainsString('<h2>Titulo</h2>', $clean);
        self::assertStringNotContainsString('<script', $clean);
        self::assertStringNotContainsString('<form', $clean);
        self::assertStringNotContainsString('<input', $clean);
        self::assertStringNotContainsString('onclick', $clean);
        self::assertStringNotContainsString('style=', $clean);
        self::assertStringNotContainsString('javascript:', $clean);
        self::assertStringNotContainsString('evil.example.org', $clean);
        self::assertStringContainsString('href="https://prefeitura.example.org/ajuda"', $clean);
        self::assertStringContainsString('rel="noopener noreferrer"', $clean);
        self::assertStringContainsString('src="/images/veredas-logo.png"', $clean);
    }
}
