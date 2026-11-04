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

// Original methodology/recognition pages use Bootstrap 4 .panel-heading/.collapse.
$accordion = $method->invoke(null,
    '<div id="accordion-metodologia">' .
    '<div id="heading-proces" class="panel-heading collapsed" role="button" tabindex="0" ' .
    'data-toggle="collapse" data-target="#collapse-proces" data-parent="#accordion-metodologia" ' .
    'aria-expanded="false" aria-controls="collapse-proces">' .
    '<h2 class="panel-title">Procés d’aprenentatge</h2></div>' .
    '<div id="collapse-proces" class="panel-collapse collapse" data-parent="#accordion-metodologia" ' .
    'aria-labelledby="heading-proces" role="region"><div class="panel-body">Resposta</div></div>' .
    '<h3><a href="#collapse-aval" data-toggle="collapse" aria-controls="collapse-aval">' .
    'Avaluació</a></h3><div id="collapse-aval" class="panel-collapse collapse">Criteris</div>' .
    '<button type="button" data-toggle="collapse" data-target="#collapse-certificat" ' .
    'onclick="alert(1)">Certificats</button>' .
    '<div id="collapse-certificat" class="panel-collapse collapse">Descarregar</div>' .
    '</div>');
expect(substr_count($accordion, 'data-toggle="collapse"') === 3,
    'safe div, anchor and button triggers are retained');
expect(str_contains($accordion, 'data-target="#collapse-proces"'),
    'Bootstrap collapse data-target retained');
expect(str_contains($accordion, 'href="#collapse-aval"'),
    'same-page accordion fragment href retained');
expect(str_contains($accordion, 'data-parent="#accordion-metodologia"'),
    'accordion group restricted to CMS ancestor retained');
expect(str_contains($accordion, 'aria-controls="collapse-proces"')
    && str_contains($accordion, 'aria-expanded="false"'),
    'aria state retained for valid accordion controls');
expect(str_contains($accordion, '<button') && str_contains($accordion, 'type="button"'),
    'safe original button trigger retained');
expect(str_contains($accordion, 'role="region"')
    && str_contains($accordion, 'aria-labelledby="heading-proces"'),
    'accordion panel accessibility retained');
expect(!str_contains($accordion, 'onclick='), 'inline JS still removed from valid buttons');

$unsafeAccordion = $method->invoke(null,
    '<div data-toggle="collapse" data-target="#top-menu" aria-expanded="false">No chrome</div>' .
    '<div data-toggle="collapse" data-target="#missing" aria-controls="missing">No panel</div>' .
    '<button data-toggle="modal" data-target="#modalOK">No modal</button>' .
    '<div id="not-a-panel" class="panel-heading"></div>' .
    '<a data-toggle="collapse" href="#not-a-panel">No invalid target</a>' .
    '<div class="panel-collapse collapse" id="collapse-safe" data-parent="#outside">' .
    'Panell</div>' .
    '<a href="javascript:alert(1)" data-toggle="collapse" data-target="#collapse-safe" ' .
    'onmouseover="alert(1)">Segur</a>' .
    '<script>alert(1)</script>');
expect(!str_contains($unsafeAccordion, 'data-target="#top-menu"')
    && !str_contains($unsafeAccordion, 'data-target="#missing"'),
    'arbitrary page chrome and nonexistent collapse targets rejected');
expect(!str_contains($unsafeAccordion, 'data-toggle="modal"')
    && !str_contains($unsafeAccordion, 'No modal'),
    'unrelated Bootstrap widgets and unsafe CMS buttons rejected');
expect(!str_contains($unsafeAccordion, 'href="#not-a-panel"'),
    'non-collapse fragment cannot be used as a trigger');
expect(!str_contains($unsafeAccordion, 'data-parent="#outside"'),
    'out-of-scope accordion group rejected');
expect(!str_contains($unsafeAccordion, 'javascript:')
    && !str_contains($unsafeAccordion, 'onmouseover')
    && !str_contains($unsafeAccordion, '<script'),
    'executable attributes, URLs and elements remain blocked');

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
// FAQ hyperlinks in the original CMS can be first-party absolute URLs or
// official external resources; preserve navigation without script schemes.
$faqLinks = $method->invoke(null,
    '<p><a href="https://www.prisma.cat/cursos">Cursos</a> ' .
    '<a href="https://xtec.gencat.cat/ca/serveis">XTEC</a> ' .
    '<a href="mailto:secretaria@prisma.cat">Secretaria</a> ' .
    '<a href="javascript:alert(1)">No segur</a> ' .
    '<a href="https://user:pass@example.com/">No credencials</a> ' .
    '<a href="//evil.example/">No extern relatiu</a>' .
    '<a href="https://example.org/recurs" target="_blank">Obrir</a></p>', true);
expect(str_contains($faqLinks, 'href="/cursos"'), 'WWW FAQ URL maps to local DEV route');
expect(str_contains($faqLinks, 'href="https://xtec.gencat.cat/ca/serveis"'), 'public XTEC link kept');
expect(str_contains($faqLinks, 'href="mailto:secretaria@prisma.cat"'), 'safe email link kept');
expect(str_contains($faqLinks, 'rel="noopener noreferrer"'), 'new-tab links secured');
expect(!str_contains($faqLinks, 'href="javascript:') && !str_contains($faqLinks, 'href="//evil'),
    'unsafe FAQ links are not clickable');
expect(!str_contains($faqLinks, 'href="https://user:pass@'),
    'userinfo URLs rejected');
$notFaqLinks = $method->invoke(null, '<a href="https://example.org/">Extern</a>');
expect(!str_contains($notFaqLinks, 'href="https://example.org/'),
    'other generic pages preserve preexisting conservative policy');

// The legacy CMS holds an empty FAQ slot between the introduction and footer
// copy. The migrated renderer must fill it, not append another section.
$slot = new ReflectionMethod(PublicGenericContentPage::class, 'fillCmsSlot');
$cms = '<div class="container"><p id="intro">Text inicial</p>' .
    '<div id="accord-llistat-preguntes" class="faq-slot"></div>' .
    '<p id="after">Text final</p></div>';
$rendered = $slot->invoke(null, $cms, 'accord-llistat-preguntes',
    '<div id="accordion" class="panel-group"><div class="panel panel-default">Resposta</div></div>');
expect(substr_count($rendered, 'id="accordion"') === 1,
    'FAQ accordion appears once in the original CMS slot');
expect(strpos($rendered, 'id="intro"') < strpos($rendered, 'id="accordion"')
    && strpos($rendered, 'id="accordion"') < strpos($rendered, 'id="after"'),
    'FAQ appears between original CMS content sections');
expect(str_contains($rendered, 'id="accord-llistat-preguntes"'),
    'original placeholder retained');
$fallback = $slot->invoke(null, '<p>Sense contenidor</p>',
    'accord-llistat-preguntes', '<div id="accordion">FAQ</div>');
expect(str_contains($fallback, 'id="accordion"'), 'missing migrated slot retains FAQ');
try {
    $slot->invoke(null, str_repeat('a', 1800001),
        'accord-llistat-preguntes', '<div>FAQ</div>');
    expect(false, 'oversized HTML must reject');
} catch (RuntimeException $e) {
    expect($e->getMessage() === 'WEB_CMS_SECTION_TOO_LARGE',
        'oversized FAQ section code');
}

echo "Public generic content sanitizer: PASS (offline, no DB)\n";
