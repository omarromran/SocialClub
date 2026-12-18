<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../backend/app/Models/functions.php';

final class ValidationTest extends TestCase
{
    public function testExternalUrlAcceptsHttpAndHttpsOnly(): void
    {
        $this->assertSame('https://example.com/a?b=1', normalizeExternalUrl(' https://example.com/a?b=1 '));
        $this->assertNull(normalizeExternalUrl('javascript:alert(1)'));
        $this->assertNull(normalizeExternalUrl('https://user:password@example.com/secret'));
    }

    public function testRenderedTextEscapesMarkupAndDoesNotCreateUnsafeLinks(): void
    {
        $html = renderLinkifiedText('<script>alert(1)</script> https://evil.example/path');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('href="https://evil.example/path"', $html);
    }
}
