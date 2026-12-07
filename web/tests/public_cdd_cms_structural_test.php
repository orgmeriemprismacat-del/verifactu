<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicCddCmsLayout.php';
require_once dirname(__DIR__) . '/app/inc/PublicCatalogReadOnlyPage.php';

function cddStructAssert(bool $ok, string $reason): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL CDD structure: {$reason}\n");
        exit(1);
    }
}

$cms = '<div class="container py-3 mb-4"><h1 class="prisma-main-title">Títol de la BD</h1>' .
    '<div class="row"><section class="col-12"><p style="margin-top:15px" class="cdd-intro-text">' .
    '<a href="https://www.prisma.cat/cursos/exemple">Consulta el curs</a></p>' .
    '<picture><img src="https://www.prisma.cat/img/cursos/cdd.jpg" alt="CDD"></picture>' .
    '<div id="cdd" class="cursos-cdd"></div>' .
    '<div id="accord" class="panel-group"></div></section></div></div>';

$courses = PublicCatalogReadOnlyPage::renderCddCourses([
    ['Curs de prova','/cursos/exemple','2026/2027','https://www.prisma.cat/img/cursos/cdd.jpg','CDD','30','40'],
    ['Imatge absent','/cursos/segon','2025/2026','https://external.invalid/image.png','No','15','15'],
]);
cddStructAssert(str_contains($courses, '30–40 h'), 'real hour range');
cddStructAssert(str_contains($courses, '15 h'), 'single duration');
cddStructAssert(str_contains($courses, 'cdd-year-group'), 'gray academic-year section wrapper');
cddStructAssert(str_contains($courses, 'cdd-card-image-fallback'), 'preserve missing-image column');
cddStructAssert(str_contains($courses, 'src="/img/cursos/cdd.jpg"'), 'normalize first-party card image');
cddStructAssert(substr_count($courses, 'col-12 col-md-4') === 2, 'balanced column for every card');
cddStructAssert(!str_contains($courses, 'external.invalid'), 'block external card images');
$previewCards = PublicCatalogReadOnlyPage::renderCddCourses([
    ['Curs de prova','/cursos/exemple','2026/2027','/img/cursos/cdd.jpg','CDD','30','30','ACRE'],
]);
$labelledCard = PublicCatalogReadOnlyPage::renderCddCourses([
    ['Curs de prova','/cursos/exemple','2026/2027','/img/cursos/cdd.jpg','CDD','30','30','ACRE','1','A1'],
]);
cddStructAssert(str_contains($labelledCard, '>A1</span>'), 'real CDD level badge appears when catalog has migrated labels');
cddStructAssert(str_contains($previewCards, 'data-codi="ACRE"'), 'safe course ID stored on preview trigger');
cddStructAssert(str_contains($previewCards, 'Mostra’n un tastet'), 'original preview button restored');
cddStructAssert(str_contains($previewCards, 'href="/competencia-digital/exemple"'), 'original accreditation editions link');
cddStructAssert(!str_contains($previewCards, 'onclick='), 'no legacy inline JS required');

// Match CursActual::mostrarCursCDD: migrated levels and profiles belong to the
// card, not only inside the modal. Every value must be escaped as text.
$richCard = PublicCatalogReadOnlyPage::renderCddCourses([
    ['Curs de prova','/cursos/exemple','2026/2027','/img/cursos/cdd.jpg','CDD',
     '30','30','ACRE','2','A2','Inicial | Intermedi','Infantil | Primària'],
]);
cddStructAssert(str_contains($richCard, 'cdd-card-levels'), 'educational levels visible');
cddStructAssert(str_contains($richCard, 'fa-signal'), 'original level icon');
cddStructAssert(str_contains($richCard, 'Inicial | Intermedi'), 'actual levels in card');
cddStructAssert(str_contains($richCard, 'cdd-card-profiles'), 'professional profiles visible');
cddStructAssert(str_contains($richCard, 'fa-tag'), 'original profile icon');
cddStructAssert(str_contains($richCard, 'Infantil | Primària'), 'actual profiles in card');
$escapedDetail = PublicCatalogReadOnlyPage::renderCddCourses([
    ['Curs de prova','/cursos/exemple','2026/2027','','','30','30',
     'ACRE','2','A2','<script>alert(1)</script>','<img src=x>'],
]);
cddStructAssert(!str_contains($escapedDetail, '<script>'), 'escape metadata markup');
cddStructAssert(!str_contains($escapedDetail, '<img src=x>'), 'escape profile markup');


$faq = '<section><h2>Preguntes freqüents</h2><div class="panel-group" id="accordion">' .
    '<div class="panel panel-default"><div class="panel-heading collapsed cdd-faq-heading" role="button" tabindex="0"' .
    ' data-toggle="collapse" data-target="#cdd-faq-collapse-0" aria-expanded="false">' .
    '<h3 class="panel-title">Una pregunta</h3></div>' .
    '<div id="cdd-faq-collapse-0" class="panel-collapse collapse" role="region">' .
    '<div class="panel-body"><p>La resposta.</p></div></div></div></div></section>';
$fragment = PublicCddCmsLayout::render($cms, 'Títol de reserva', $courses, $faq);
cddStructAssert(substr_count($fragment, '<h1') === 1, 'do not duplicate CMS H1');
cddStructAssert(str_contains($fragment, 'class="container py-3 mb-4"'), 'preserve hyphenated layout classes');
cddStructAssert(str_contains($fragment, 'href="/cursos/exemple"'), 'normalize links from own production host');
cddStructAssert(str_contains($fragment, 'src="/img/cursos/cdd.jpg"'), 'normalize original image URLs');
cddStructAssert(!str_contains($fragment, 'https://www.prisma.cat'), 'do not leak PROD image origin');
cddStructAssert(!str_contains($fragment, 'Títol de reserva'), 'use real CMS H1');

$dom = new DOMDocument('1.0', 'UTF-8');
$old = libxml_use_internal_errors(true);
$dom->loadHTML('<?xml encoding="UTF-8"?><main>' . $fragment . '</main>', LIBXML_NONET);
libxml_clear_errors();
libxml_use_internal_errors($old);
$cdd = $dom->getElementById('cdd');
$accordion = $dom->getElementById('accord');
cddStructAssert($cdd instanceof DOMElement, 'CMS courses slot');
cddStructAssert($accordion instanceof DOMElement, 'CMS FAQ slot');
cddStructAssert($cdd->getElementsByTagName('article')->length === 2, 'courses inserted server-side in CMS');
cddStructAssert($accordion->getElementsByTagName('h3')->length === 1, 'original FAQ H3 heading inserted in CMS');
cddStructAssert(str_contains($fragment, 'cdd-faq-heading'), 'Bootstrap accordion trigger retained');
cddStructAssert(str_contains($fragment, 'data-toggle="collapse"'), 'Bootstrap collapse behavior');
cddStructAssert($accordion->getElementsByTagName('details')->length === 0, 'no native details replacing original FAQ');
cddStructAssert(!str_contains($fragment, 'catalog-courses-slot'), 'no extra course wrapper');
cddStructAssert(!str_contains($fragment, 'catalog-faq-slot'), 'no extra FAQ wrapper');

// The real historic CMS can put #cdd *outside* the introduction's container.
// The original AJAX supplied a .container for those courses; without it the
// heading and two-column cards stretch to the full viewport (reported screenshot).
$outsideCms = '<div class="container py-3 mb-4">' .
    '<h1 class="prisma-main-title">Introducció CDD</h1><p>Text del CMS.</p></div>' .
    '<div id="cdd" class="cursos-cdd"></div><div id="accord"></div>';
$outside = PublicCddCmsLayout::render($outsideCms, 'CDD', $courses, '');
$outerDom = new DOMDocument('1.0', 'UTF-8');
$previous = libxml_use_internal_errors(true);
$outerDom->loadHTML('<?xml encoding="UTF-8"?><main>' . $outside . '</main>', LIBXML_NONET);
libxml_clear_errors();
libxml_use_internal_errors($previous);
$outerSlot = $outerDom->getElementById('cdd');
cddStructAssert($outerSlot instanceof DOMElement, 'external CMS slot exists');
$outerXPath = new DOMXPath($outerDom);
$innerContainer = $outerXPath->query(
    './div[contains(concat(" ", normalize-space(@class), " "), " cdd-catalog-container ")]',
    $outerSlot
);
cddStructAssert($innerContainer !== false && $innerContainer->length === 1,
    'external CDD slot has one original-style Bootstrap container');
cddStructAssert($outerSlot->getElementsByTagName('article')->length === 2,
    'every year-card remains inside the centered container');
cddStructAssert(substr_count($outside, 'cdd-catalog-container') === 1,
    'no duplicate course containers');


// The original CDD page showed pagina.MODIFICAT beside the introduction.
// It must not be hard-coded to a screenshot date, and must not render twice.
cddStructAssert(
    PublicCddCmsLayout::modificationLabel('2026-08-03 12:30:00')
        === "Darrera actualització: 3 d'agost del 2026",
    'Catalan original last-modified date'
);
cddStructAssert(
    PublicCddCmsLayout::modificationLabel('2026-04-01')
        === "Darrera actualització: 1 d'abril del 2026",
    'Catalan month elision'
);
cddStructAssert(
    PublicCddCmsLayout::modificationLabel('2026-02-30') === '',
    'impossible date must not be shown'
);
cddStructAssert(
    PublicCddCmsLayout::modificationLabel('') === '',
    'missing modification date must not be invented'
);
$withDate = PublicCddCmsLayout::render(
    $outsideCms, 'CDD', $courses, '', '2026-08-03 12:30:00'
);
cddStructAssert(substr_count($withDate, 'Darrera actualització') === 1,
    'single factual CMS modification date');
cddStructAssert(
    strpos($withDate, 'Darrera actualització') < strpos($withDate, 'id="cdd"'),
    'date must be before the full-width course band'
);
$withPlaceholder = PublicCddCmsLayout::render(
    '<div class="container"><h1>CDD</h1><div id="modificacio"></div></div>' .
    '<div id="cdd"></div>',
    'CDD', $courses, '', '2026-08-03'
);
cddStructAssert(substr_count($withPlaceholder, 'Darrera actualització') === 1,
    'original #modificacio placeholder reused exactly once');

cddStructAssert(!str_contains($fragment, 'cdd-catalog-container'),
    'CMS slot already nested in .container must not be double-wrapped');


$empty = PublicCddCmsLayout::render('', 'Competència Digital Docent', $courses, $faq);
cddStructAssert(str_contains($empty, 'id="catalog-courses-slot"'), 'missing CMS fallback course placement');
cddStructAssert(str_contains($empty, 'id="catalog-faq-slot"'), 'missing CMS fallback FAQ placement');
cddStructAssert(substr_count($empty, '<h1') === 1, 'one fallback heading');

$malicious = '<div class="col-12"><a href="javascript:alert(1)" onclick="bad()">Text</a>' .
    '<img src="https://evil.example/track.png" onerror="bad()">' .
    '<img src="/img/safe.webp" alt="Bona" onerror="bad()">' .
    '<p style="background-image:url(javascript:alert(1));margin-top:10px">Segur</p>' .
    '<script>alert("bad")</script><iframe src="https://evil.example/"></iframe>' .
    '<form action="/pagament"><input></form></div>';
$safe = PublicCddCmsLayout::sanitize($malicious);
cddStructAssert(str_contains($safe, 'class="col-12"'), 'safe class survives');
cddStructAssert(str_contains($safe, 'src="/img/safe.webp"'), 'safe local image survives');
cddStructAssert(str_contains($safe, 'margin-top:10px'), 'safe inline layout');
foreach (['javascript:', 'onclick=', 'onerror=', 'evil.example', '<script',
    '<iframe', '<form', 'background-image'] as $blocked) {
    cddStructAssert(!str_contains($safe, $blocked), 'reject active content: ' . $blocked);
}

try {
    PublicCddCmsLayout::render('<div id="cdd"></div><div id="cdd"></div>', 'CDD', $courses, '');
    cddStructAssert(false, 'duplicate CMS ID must be rejected');
} catch (RuntimeException $e) {
    cddStructAssert($e->getMessage() === 'WEB_CDD_CMS_AMBIGUOUS_SLOT', 'dedicated ambiguity guard');
}

$page = PublicCatalogReadOnlyPage::buildPage('cdd', [
    ['Curs de prova','/cursos/exemple','2026/2027','/img/cursos/cdd.jpg','CDD','30','30'],
], [], $cms);
$canonical = '<div class="prisma-header"><nav id="navBarPrisma">Navegació comuna</nav></div>';
$decorated = PublicPrismaShell::decorateWithHeader($page, $canonical);
cddStructAssert(str_contains($decorated, 'fonts.googleapis.com'), 'shared fonts');
cddStructAssert(str_contains($decorated, '/js1619773569/public-prisma-shell.js'), 'shared JS');
cddStructAssert(str_contains($decorated, 'id="navBarPrisma"'), 'canonical nav');
cddStructAssert(str_contains($decorated, 'class="prisma-footer"'), 'canonical footer');
cddStructAssert(!str_contains($page, 'id="news"'), 'no duplicate footer newsletter');
cddStructAssert(!str_contains($page, 'public-prisma-cdd-shell.js'), 'no legacy CDD shell');
cddStructAssert(!str_contains($page, 'mostrarCDD.min.js'), 'no old WWW code');

echo "CDD CMS/layout pure regressions PASS (no DB, network or SMTP)\n";
