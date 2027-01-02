<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicPrismaSummary.php';

function summaryAssert(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "WEB SUMMARY FAIL: " . $why . PHP_EOL);
        exit(1);
    }
}
$description = '<p>Una descripció <strong>amb format</strong>.</p>' .
    '<ul><li>Primera línia</li><li><em>Segona línia</em></li></ul>' .
    '<p><a href="https://www.prisma.cat/cursos/curs-exemple">Veure curs</a></p>' .
    '<script>window.location="https://attacker.test";</script>' .
    '<img src=x onerror=alert(1)>' .
    '<a href="javascript:alert(1)">Enllaç insegur</a>';
$safe = PublicPrismaSummary::safeDescription($description);
summaryAssert(!str_contains($safe, 'attacker.test'), 'no script URL or body');
summaryAssert(!str_contains($safe, 'onerror'), 'no event handlers');
summaryAssert(!str_contains($safe, 'href="javascript:'), 'no JS URL');
if (class_exists(DOMDocument::class)) {
    summaryAssert(str_contains($safe, '<strong>amb format</strong>'), 'retain strong formatting');
    summaryAssert(str_contains($safe, '<ul>'), 'retain lists');
    summaryAssert(str_contains($safe, 'href="/cursos/curs-exemple"'), 'normalize WWW links locally');
}
summaryAssert(PublicPrismaSummary::localImage(
    'https://www.prisma.cat/img/cursos/exemple.webp') === '/img/cursos/exemple.webp',
    'normalize owned image');
summaryAssert(PublicPrismaSummary::localImage('https://evil.example/track.png') === '',
    'block remote image');
// The course-cover selector must not surface a DB path to a missing file
// or a remote WWW image. This does not create a test fixture in public/.
$coverReader = new ReflectionMethod(PublicPrismaSummary::class, 'courseCover');
$missingCover = $coverReader->invoke(null, [
    ['/img/cursos/summary-nonexistent-fixture-20261117.jpg', 'Gran'],
    ['https://evil.example/photo.jpg', 'Externa'],
]);
summaryAssert($missingCover === ['', ''],
    'unpublished and remote course covers never become a broken preview');
summaryAssert(PublicPrismaSummary::localImage('/img/../private/test.jpg') === '',
    'block directory traversal');

$course = [
    'kind' => 'course',
    'code' => 'ABC',
    'title' => 'Títol <amb injecció>',
    'descriptionHtml' => $safe,
    'url' => '/cursos/curs-exemple',
    'image' => '/img/cursos/exemple.jpg',
    'alt' => 'Fotografia del curs',
    'videoId' => 'AbCdE_fGh12',
    'hours' => '30 h',
    'levels' => ['Inicial','Intermedi'],
    'profiles' => ['Diversitat'],
    'cdd' => 'A1',
    'enrollmentOpen' => true,
    'subsidized' => false,
    'pendingProfile' => false,
    'priceLabel' => '80–90 €',
];
$html = PublicPrismaSummary::renderHtml($course, 'abc');
summaryAssert(str_contains($html, 'data-prisma-summary-critical="1"'),
    'the shared summary carries resilient layout styles even without HTTP CSS');
summaryAssert(str_contains($html, 'data-summary-layout="original"'),
    'the shared summary explicitly renders the original PrisMa layout');
summaryAssert(str_contains($html, 'data-summary-build="20261117-original-sidebar"'),
    'AJAX response has the expected visual deployment revision');
summaryAssert(str_contains($html, 'var(--bg-button-close-modal,#212121)') &&
    str_contains($html, 'var(--bg-mes-info,#e8ecf5)') &&
    str_contains($html, 'flex:0 0 66.666667%') &&
    str_contains($html, 'flex:0 0 33.333333%'),
    'AJAX carries original close button, pale footer and 8/4 fallback CSS');
summaryAssert(str_contains($html, 'video-responsive video-tastet'),
    'original video container is preserved');
summaryAssert(str_contains($html, 'youtube-btn position-absolute summary-play'),
    'original YouTube play control is preserved without eager iframe');
summaryAssert(str_contains($html, 'object-fit:contain') &&
    str_contains($html, 'aspect-ratio:16/9'),
    'video poster uses exactly the 16:9 original presentation region');
summaryAssert(str_contains($html, 'd-flex flex-row summary-content') &&
    str_contains($html, 'col-md-8 summary-primary') &&
    str_contains($html, 'col-md-4 d-flex flex-column border-left'),
    'original 8/4 title-details layout is restored');
summaryAssert(str_contains($html, 'modal-footer border-0') &&
    str_contains($html, 'Més informació'),
    'original footer action is restored instead of the blue side-column CTA');
summaryAssert(str_contains($html, 'overflow-y:auto'),
    'long summary content remains scrollable within the viewport');
summaryAssert(str_contains($html, 'loading="eager" decoding="async"'),
    'AJAX-loaded original poster is not deferred beyond modal opening');
summaryAssert(str_contains($html,
    '<div class="modal-descripcio-curta summary-description">'),
    'multi-paragraph editorial content is wrapped in valid block markup');
$simpleCourse = $course;
$simpleCourse['descriptionHtml'] = '<p>Text curt del curs</p>';
$simpleHtml = PublicPrismaSummary::renderHtml($simpleCourse, 'simple');
summaryAssert(str_contains($simpleHtml,
    '<p class="modal-descripcio-curta summary-description">Text curt del curs</p>'),
    'one simple paragraph has the exact legacy P element and classes');
$twoParagraphs = $course;
$twoParagraphs['descriptionHtml'] = '<p>Primer</p><p>Segon</p>';
$twoHtml = PublicPrismaSummary::renderHtml($twoParagraphs, 'double');
summaryAssert(str_contains($twoHtml,
    '<div class="modal-descripcio-curta summary-description"><p>Primer</p><p>Segon</p></div>'),
    'two paragraphs are never nested in an invalid P element');
summaryAssert(!str_contains($html, 'CURS</span>'),
    'original title is not prefixed by the new synthetic CURS label');
summaryAssert(substr_count($html, 'data-prisma-summary-critical="1"') === 1,
    'one critical fallback per summary modal');

foreach ([
    'class="veure-tastet prisma-summary-modal modal fade"',
    'id="veure_tastet_abc"',
    'data-summary-kind="course"',
    'Títol &lt;amb injecció&gt;',
    '<ul class="summary-facts">',
    '30 hores',
    '>Inicial</span>',
    '>Intermedi</span>',
    'Edicions amb perfil',
    '+ info</a>',
    '80–90 €',
    'href="/inscripcions/curs-exemple"',
    'href="/regal/curs-exemple"',
    'href="/perfils-professionals/curs-exemple"',
    'CDD A1',
    'data-summary-video="AbCdE_fGh12"',
    'href="/cursos/curs-exemple"',
    'src="/img/cursos/exemple.jpg"',
] as $needle) summaryAssert(str_contains($html, $needle), 'course markup: ' . $needle);
summaryAssert(!str_contains($html, '<iframe'), 'video iframe is added only by explicit play');
summaryAssert(!str_contains($html, '<form'), 'no unauthorized checkout in read-only modal');
summaryAssert(!str_contains($html, '<form'), 'summary navigation never writes checkout');
summaryAssert(!str_contains($html, 'Perfils</span>'),
    'original course sidebar does not flatten profile names into a value');
summaryAssert(!str_contains($html, 'src="https://'),
    'no external media or payment URLs in preview');
summaryAssert(!str_contains($html, 'onclick='), 'no legacy inline JS');
summaryAssert(!str_contains($html, '<script'), 'description cannot inject script');

// No public future edition: the CTA must not imply that enrollment is open.
$closed = $course;
$closed['enrollmentOpen'] = false;
$closed['priceLabel'] = '';
$closedHtml = PublicPrismaSummary::renderHtml($closed, 'closed');
summaryAssert(!str_contains($closedHtml, '/inscripcions/') &&
    !str_contains($closedHtml, '/regal/'),
    'closed or unverified edition never activates enrollment/gift');
summaryAssert(str_contains($closedHtml, 'Consulta preus'),
    'missing tariff does not invent a price');

// A pending accreditation can justify the +info link, but it must never
// be named or claimed to be a confirmed profile.
$pendingOnly = $course;
$pendingOnly['profiles'] = [];
$pendingOnly['pendingProfile'] = true;
$pendingHtml = PublicPrismaSummary::renderHtml($pendingOnly, 'pending');
summaryAssert(str_contains($pendingHtml, 'Edicions amb perfil') &&
    str_contains($pendingHtml, 'href="/perfils-professionals/curs-exemple"'),
    'registered pending profile retains the original +info link');
$noProfile = $pendingOnly;
$noProfile['pendingProfile'] = false;
$noProfileHtml = PublicPrismaSummary::renderHtml($noProfile, 'noprofile');
summaryAssert(!str_contains($noProfileHtml, 'Edicions amb perfil'),
    'missing profile data cannot invent a recognized edition');
$singleLevel = $course;
$singleLevel['levels'] = ['Secundària'];
$singleLevelHtml = PublicPrismaSummary::renderHtml($singleLevel, 'onelevel');
summaryAssert(str_contains($singleLevelHtml, 'summary-fact-label">Nivell</span>') &&
    !str_contains($singleLevelHtml, 'summary-fact-label">Nivells</span>'),
    'one verified level uses the historical singular label');

$subsidized = $course;
$subsidized['subsidized'] = true;
$subsidized['priceLabel'] = 'Subvencionat';
$subsidizedHtml = PublicPrismaSummary::renderHtml($subsidized, 'subsidized');
summaryAssert(str_contains($subsidizedHtml, 'Subvencionat') &&
    str_contains($subsidizedHtml, '/inscripcions/') &&
    !str_contains($subsidizedHtml, '/regal/'),
    'subsidized course keeps enrollment and suppresses gift');

$priceParser = new ReflectionMethod(PublicPrismaSummary::class, 'publicPriceCents');
summaryAssert($priceParser->invoke(null, '80.50') === 8050,
    'published preview money uses exact cents');
summaryAssert($priceParser->invoke(null, '90.00') === 9000,
    'published preview base tariff uses exact cents');
summaryAssert($priceParser->invoke(null, '80.999') === null,
    'invalid money decimals are never advertised');
$priceFormatter = new ReflectionMethod(PublicPrismaSummary::class, 'formatPublicPrice');
summaryAssert($priceFormatter->invoke(null, 8050) === '80,50' &&
    $priceFormatter->invoke(null, 9000) === '90',
    'original public euro display stays compact');

$pack = [
    'kind' => 'pack', 'title' => 'Pack <n>', 'url' => '/packs/pack-digital',
    'descriptionHtml' => '<p>Dos cursos</p>', 'image' => '', 'alt' => '',
    'videoId' => '', 'hours' => '20 h · 30 h', 'levels' => [], 'profiles' => [],
    'items' => [['Educació digital', '20 h'], ['Atenció a la diversitat', '30 h']], 'cdd' => ''
];
$packHtml = PublicPrismaSummary::renderHtml($pack, '123');
summaryAssert(str_contains($packHtml, 'data-prisma-summary-critical="1"'),
    'pack uses the same resilient shared summary renderer');
summaryAssert(str_contains($packHtml, 'class="veure-tastet prisma-summary-modal modal fade"'),
    'course and pack use identical modal root');
summaryAssert(str_contains($packHtml, 'data-summary-kind="pack"'), 'pack context');
summaryAssert(str_contains($packHtml, '<div class="etiquetaPack position-absolute">'),
    'pack uses the original diagonal ribbon above the cover');
summaryAssert(str_contains($packHtml, 'data-summary-layout="original"'),
    'pack also uses the original common component');
summaryAssert(str_contains($packHtml, 'Més informació'),
    'pack shares the original footer CTA');
summaryAssert(str_contains($packHtml, 'href="/packs/pack-digital"'), 'pack link');
summaryAssert(str_contains($packHtml, '20 h · 30 h'), 'pack duration');
summaryAssert(str_contains($packHtml, 'Cursos inclosos'), 'pack contents section');
summaryAssert(str_contains($packHtml, 'Educació digital'), 'included course name');
summaryAssert(str_contains($packHtml, '(20 h)'), 'included course duration');
summaryAssert(!str_contains($packHtml, 'data-summary-video='), 'no fake pack video');
summaryAssert(!str_contains($packHtml, 'src="https://'), 'no cross-origin imagery');
summaryAssert(!str_contains($packHtml, '/inscripcions/') &&
    !str_contains($packHtml, '/regal/') &&
    !str_contains($packHtml, 'Preu</span>'),
    'pack never inherits unverified course enrollment and price');

$invalid = $course;
$invalid['url'] = 'javascript:alert(1)';
try {
    PublicPrismaSummary::renderHtml($invalid, 'abc');
    summaryAssert(false, 'must reject invalid course URLs');
} catch (RuntimeException $e) {
    summaryAssert($e->getMessage() === 'WEB_SUMMARY_MODEL_INVALID', 'typed model rejection');
}
putenv('SIF_ENV=development');
putenv('WEB_CATALOG_READ_ONLY_ENABLED=1');
$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['codi' => 'ABC', 'tipus' => '0', 'scope' => 'cdd'];
summaryAssert(PublicPrismaSummary::request() === ['course','ABC','cdd'], 'CDD request');
$_GET = ['codi' => '123', 'tipus' => '1', 'dispositiu' => 'ordinador'];
summaryAssert(PublicPrismaSummary::request() === ['pack','123','catalog'], 'pack request');
// jQuery's cache:false adds a numeric cache-buster to the original home AJAX.
$_GET = ['dispositiu' => 'ordinador', 'codi' => 'ORT', 'tipus' => '0',
    '_' => '1793885240788'];
summaryAssert(PublicPrismaSummary::request() === ['course','ORT','catalog'],
    'legacy homepage jQuery cache-buster does not cause HTTP 400');

// The professional-profiles page can be active before the full catalog.
putenv('WEB_PROFILES_READ_ONLY_ENABLED=1');
putenv('WEB_CATALOG_READ_ONLY_ENABLED=0');
$_GET = ['codi' => 'ABC', 'tipus' => '0', 'scope' => 'profile'];
summaryAssert(PublicPrismaSummary::request() === ['course','ABC','profile'],
    'profile preview uses the independent DEV profiles gate');
$_GET = ['codi' => '123', 'tipus' => '1', 'scope' => 'profile'];
try {
    PublicPrismaSummary::request();
    summaryAssert(false, 'pack cannot use profile scope');
} catch (RuntimeException $e) {
    summaryAssert($e->getCode() === 400, 'profile mode rejects packs');
}
putenv('WEB_PROFILES_READ_ONLY_ENABLED=0');
$_GET = ['codi' => 'ABC', 'tipus' => '0', 'scope' => 'profile'];
try {
    PublicPrismaSummary::request();
    summaryAssert(false, 'disabled profile page cannot open profile modal');
} catch (RuntimeException $e) {
    summaryAssert($e->getCode() === 503, 'profile preview retains DEV gate');
}
$_GET = ['codi' => 'ABC', 'tipus' => '0', 'scope' => 'catalog'];
try {
    PublicPrismaSummary::request();
    summaryAssert(false, 'catalog remains independently disabled');
} catch (RuntimeException $e) {
    summaryAssert($e->getCode() === 503, 'catalog rollout is unchanged');
}
putenv('WEB_PROFILES_READ_ONLY_ENABLED=1');
putenv('WEB_CATALOG_READ_ONLY_ENABLED=1');

putenv('WEB_CATALOG_READ_ONLY_ENABLED=0');
putenv('WEB_TASTETS_READ_ONLY_ENABLED=1');
$_GET = ['codi' => 'MED', 'tipus' => '0', 'scope' => 'tastet'];
summaryAssert(PublicPrismaSummary::request() === ['course','MED','tastet'],
    'active tastet uses own read-only gate independent of the catalog');
$_GET = ['codi' => 'MED', 'tipus' => '1', 'scope' => 'tastet'];
try {
    PublicPrismaSummary::request();
    summaryAssert(false, 'pack must not use tastet scope');
} catch (RuntimeException $e) {
    summaryAssert($e->getCode() === 400, 'tastet rejects pack request');
}
putenv('WEB_TASTETS_READ_ONLY_ENABLED=0');
$_GET = ['codi' => 'MED', 'tipus' => '0', 'scope' => 'tastet'];
try {
    PublicPrismaSummary::request();
    summaryAssert(false, 'tastet preview gated when disabled');
} catch (RuntimeException $e) {
    summaryAssert($e->getCode() === 503, 'tastet gate required');
}
putenv('WEB_CATALOG_READ_ONLY_ENABLED=1');
putenv('WEB_TASTETS_READ_ONLY_ENABLED=1');



foreach ([
    ['codi' => 'ABC', 'tipus' => '1', 'scope' => 'cdd'],
    ['codi' => '../private', 'tipus' => '0'],
    ['codi' => 'ABC', 'tipus' => '12'],
    ['codi' => 'ABC', 'tipus' => '0', 'query' => 'bad'],
    ['codi' => 'ABC', 'tipus' => '0', '_' => 'not-a-number'],
    ['codi' => 'ABC', 'tipus' => '0', '_' => ['123']],
] as $bad) {
    $_GET = $bad;
    try {
        PublicPrismaSummary::request();
        summaryAssert(false, 'must reject invalid request');
    } catch (RuntimeException $e) {
        summaryAssert($e->getCode() === 400, 'invalid input returns 400');
    }
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET = ['codi' => 'ABC'];
try {
    PublicPrismaSummary::request();
    summaryAssert(false, 'must reject POST');
} catch (RuntimeException $e) {
    summaryAssert($e->getCode() === 405, 'POST returns 405');
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'www.prisma.cat';
try {
    PublicPrismaSummary::request();
    summaryAssert(false, 'must not enable DEV on PROD');
} catch (RuntimeException $e) {
    summaryAssert($e->getCode() === 503, 'production host rejected');
}
putenv('SIF_ENV=production');
putenv('WEB_CATALOG_READ_ONLY_ENABLED=0');
putenv('WEB_PROFILES_READ_ONLY_ENABLED=0');
putenv('WEB_TASTETS_READ_ONLY_ENABLED=0');
foreach (['catalog','cdd','profile','tastet'] as $scope) {
    $_GET = ['codi' => 'ABC', 'tipus' => '0', 'scope' => $scope];
    summaryAssert(PublicPrismaSummary::request() === ['course','ABC',$scope], 'production scoped summary without flags');
}
echo "Shared WEB summary model/HTML/gates PASS (without database or HTTP)" . PHP_EOL;
