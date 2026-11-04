<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicCatalogReadOnlyPage.php';

function cddLayoutAssert(bool $ok, string $message): void
{
    if (!$ok) { fwrite(STDERR, "FAIL: " . $message . "\n"); exit(1); }
}

$courses = [
    ['Curs <segur>', '/cursos/curs-segur', '2026/2027', '/img/cursos/cdd.jpg', 'Imatge "segura"', '30', '30', 'ACRE'],
    ['Curs anterior', '/cursos/curs-anterior', '2025/2026', 'https://invalid.example/image.jpg', 'No'],
];
$html = PublicCatalogReadOnlyPage::buildPage('cdd', $courses, [
    ['Pregunta <segura>', '<p>Resposta segura.</p>'],
], '');
foreach ([
    'class="prisma-container"', 'id="contingut_perfils"',
    '/css1619773569/cdd.min.css', '/css1619773569/prisma-resum.css',
    '/js1619773569/prisma-resum.js',
    'id="catalog-courses-slot"', 'id="catalog-faq-slot"',
    'class="cdd-year-group"', 'class="panel-group"',
    'data-toggle="collapse"', 'class="panel-body"',
    'Mostra’n un tastet', 'data-codi="ACRE"',
    '/cursos/curs-segur', 'Curs &lt;segur&gt;',
    'Imatge &quot;segura&quot;', '2025/2026', 'Pregunta &lt;segura&gt;',
] as $needle) {
    cddLayoutAssert(str_contains($html, $needle), 'expected SSR fragment: ' . $needle);
}
$cssBase = '/css1619773569/estructura.min.css?ver=6.3';
$cssPage = '/css1619773569/pagina.min.css?ver=7.0';
$cssCdd = '/css1619773569/cdd.min.css?ver=7.2-web-dev-9';
cddLayoutAssert(str_contains($html, $cssBase), 'load original Bootstrap/Prisma base explicitly');
cddLayoutAssert(strpos($html, $cssBase) < strpos($html, $cssPage),
    'core stylesheet must come before page CSS');
cddLayoutAssert(strpos($html, $cssPage) < strpos($html, $cssCdd),
    'CDD-specific stylesheet must come last in page CSS cascade');
cddLayoutAssert(!str_contains($html, 'www.prisma.cat'), 'no PROD asset origin');
cddLayoutAssert(!str_contains($html, 'invalid.example'), 'reject external course images');
cddLayoutAssert(!str_contains($html, 'googletagmanager'), 'no tracking');
cddLayoutAssert(!str_contains($html, 'mostrarCDD.min.js'), 'no legacy JS');
cddLayoutAssert(!str_contains($html, '/js1619773569/cdd-tastet.js'), 'no CDD-only modal JS');
cddLayoutAssert(!str_contains($html, '<details>'), 'no native FAQ replacement');
cddLayoutAssert(!str_contains($html, 'onclick='), 'no inline legacy tastet actions');
foreach (['javascript:alert(1)', '//evil.tld/path', '/cursos/../../private'] as $bad) {
    try {
        PublicCatalogReadOnlyPage::renderCddCourses([
            ['Test', $bad, '2026/2027', '', ''],
        ]);
        cddLayoutAssert(false, 'accepted unsafe link');
    } catch (RuntimeException $error) {
        cddLayoutAssert($error->getMessage() === 'WEB_CATALOG_ROW_INVALID', 'reject link');
    }
}

$sampleHeader = '<div class="prisma-header"><nav id="navBarPrisma">Navegació comuna</nav></div>';
$decorated = PublicPrismaShell::decorateWithHeader($html, $sampleHeader);
cddLayoutAssert(str_contains($decorated, '/css1619773569/header.min.css'), 'shared CSS');
cddLayoutAssert(substr_count($decorated, '/css1619773569/estructura.min.css') === 1,
    'shared shell must not duplicate core CSS when CDD already loads it');
cddLayoutAssert(str_contains($decorated, '/css1619773569/footer.min.css'), 'shared footer CSS');
cddLayoutAssert(str_contains($decorated, '/js1619773569/public-prisma-shell.js'), 'shared JS');
cddLayoutAssert(!str_contains($decorated, '/js1619773569/public-prisma-cdd-shell.js'), 'no duplicate CDD JS');
cddLayoutAssert(substr_count($decorated, '<header>') === 1, 'one canonical header');
$subv = PublicCatalogReadOnlyPage::buildPage('subvencionats', [
    ['Test', '/cursos/curs-segur', '2026/2027'],
], []);
cddLayoutAssert(!str_contains($subv, 'public-prisma-cdd-shell.js'),
    'other catalogs retain their own gate/layout');
if (class_exists(DOMDocument::class)) {
    $cms = '<p>Contingut CMS real.</p><div id="cdd"></div>' .
        '<script>alert("x")</script><form action="/pagament/antic">' .
        '<button>Pagar</button></form>';
    $rendered = PublicCatalogReadOnlyPage::buildPage('cdd', $courses, [], $cms);
    cddLayoutAssert(str_contains($rendered, 'Contingut CMS real.'),
        'show original CMS content');
    cddLayoutAssert(!str_contains($rendered, '<script>alert'), 'drop CMS scripts');
    cddLayoutAssert(!str_contains($rendered, '<form'), 'drop CMS forms');
}
echo "Public CDD Prisma layout checks PASS (no DB, no HTTP, no SMTP)\n";
