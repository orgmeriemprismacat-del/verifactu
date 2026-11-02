<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/PublicGenericContentPage.php';

if (!class_exists(DOMDocument::class)) {
    fwrite(STDERR, "DOM extension required\n");
    exit(2);
}
function expect(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
}
$method = new ReflectionMethod(PublicGenericContentPage::class, 'sanitize');
$source = '<div id="one" class="safe">' .
    '<p onclick="alert(1)" style="color:red">Hola <a href="javascript:alert(1)">link</a></p>' .
    '<script>fetch("https://example.com")</script>' .
    '<form action="/pay"><input name="secret"></form>' .
    '<img src="https://www.prisma.cat/img/prod.jpg" onerror="bad()">' .
    '<img src="/img/local.jpg" alt="Imatge">' .
    '<a href="/qui-som">Nosaltres</a></div>';
$result = $method->invoke(null, $source);
expect(is_string($result), 'sanitizer returns HTML');
expect(str_contains($result, 'Hola'), 'text is retained');
expect(!str_contains($result, '<script') && !str_contains($result, '<form'), 'active elements removed');
expect(!str_contains($result, 'onclick') && !str_contains($result, 'onerror'), 'event handlers removed');
expect(!str_contains($result, 'style='), 'inline styles removed');
expect(!str_contains($result, 'javascript:'), 'executable links removed');
expect(!str_contains($result, 'https://www.prisma.cat'), 'production assets not requested');
expect(str_contains($result, 'src="/img/local.jpg"'), 'local safe image permitted');
expect(str_contains($result, 'href="/qui-som"'), 'local safe links retained');
try {
    $method->invoke(null, str_repeat('x', 250001));
    expect(false, 'oversized content must reject');
} catch (RuntimeException $e) {
    expect($e->getMessage() === 'WEB_CMS_CONTENT_TOO_LARGE', 'oversized content code');
}
echo "Public generic content sanitizer: PASS (offline, no DB)\n";
