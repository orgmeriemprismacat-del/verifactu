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
expect(str_contains($result, 'src="/img/prod.jpg"'), 'historical WWW image is mapped to local WEB asset');
expect(!str_contains($result, 'onerror'), 'legacy image event handler removed');

$images = '<figure class="imatges-qui-som"><picture>' .
    '<source type="image/webp" data-srcset="https://www.prisma.cat/img/qui-som-gestio.webp">' .
    '<source type="image/jpeg" data-srcset="/img/qui-som-gestio.jpg">' .
    '<img class="lazyload w-100" data-src="https://www.prisma.cat/img/qui-som-gestio.jpg" ' .
    'src="data:image/gif;base64,AA==" alt="Equip">' .
    '</picture><figcaption>Nosaltres</figcaption></figure>';
$normalizedImages = $method->invoke(null, $images);
expect(str_contains($normalizedImages, '<figure'), 'figure wrapper kept');
expect(str_contains($normalizedImages, '<picture'), 'responsive picture wrapper kept');
expect(str_contains($normalizedImages, 'srcset="/img/qui-som-gestio.webp"'), 'safe webp source normalized');
expect(str_contains($normalizedImages, 'srcset="/img/qui-som-gestio.jpg"'), 'safe jpeg source normalized');
expect(str_contains($normalizedImages, 'src="/img/qui-som-gestio.jpg"'), 'legacy data-src becomes native src');
expect(str_contains($normalizedImages, 'Nosaltres'), 'caption kept');
expect(!str_contains($normalizedImages, 'data-src'), 'legacy lazyload attributes are removed');
expect(!str_contains($normalizedImages, 'data:image/gif'), '1px placeholder removed');
expect(!str_contains($normalizedImages, 'https://www.prisma.cat'), 'never contact production assets');
$evilImages = $method->invoke(null,
    '<img src="https://evil.example/img/unsafe.jpg" onerror="alert(1)">' .
    '<img data-src="https://www.prisma.cat.evil.example/img/unsafe.jpg">' .
    '<img data-src="/img/../../private/secret.jpg">' .
    '<img data-src="/img/%2e%2e/config.jpg">' .
    '<img data-src="javascript:alert(1)">' .
    '<img data-srcset="/img/ok.jpg 1x, https://evil.example/img/bad.jpg 2x">' .
    '<img src="/img/valid.jpg" data-srcset="/img/valid.jpg 1x, /img/valid-2.jpg 2x">');
expect(!str_contains($evilImages, 'unsafe.jpg'), 'remote image hosts rejected');
expect(!str_contains($evilImages, 'secret.jpg'), 'path traversal rejected');
expect(!str_contains($evilImages, '%2e'), 'encoded traversal rejected');
expect(!str_contains($evilImages, 'javascript:'), 'JS URLs rejected');
expect(!str_contains($evilImages, 'srcset="/img/ok.jpg'), 'mixed unsafe srcset entirely rejected');
expect(str_contains($evilImages, 'srcset="/img/valid.jpg 1x, /img/valid-2.jpg 2x"'),
    'safe native srcset retained');
$normalizer = new ReflectionMethod(PublicGenericContentPage::class, 'normalizeImageUrl');
expect($normalizer->invoke(null, 'http://www.prisma.cat/img/qui-som-suport.jpg')
    === '/img/qui-som-suport.jpg', 'HTTP WWW legacy URL is converted locally');
expect($normalizer->invoke(null, '/img/qui-som-suport.jpg')
    === '/img/qui-som-suport.jpg', 'local assets remain unchanged');
expect($normalizer->invoke(null, 'https://images.other.example/img/x.jpg') === null,
    'non-allowlisted external host rejected');
expect($normalizer->invoke(null, 'https://www.prisma.cat@evil.example/img/x.jpg') === null,
    'userinfo-domain confusion rejected');
expect($normalizer->invoke(null, '//evil.example/img/x.jpg') === null,
    'protocol-relative URLs rejected');

expect(str_contains($result, 'href="/qui-som"'), 'local safe links retained');
try {
    $method->invoke(null, str_repeat('x', 250001));
    expect(false, 'oversized content must reject');
} catch (RuntimeException $e) {
    expect($e->getMessage() === 'WEB_CMS_CONTENT_TOO_LARGE', 'oversized content code');
}
echo "Public generic content sanitizer: PASS (offline, no DB)\n";
