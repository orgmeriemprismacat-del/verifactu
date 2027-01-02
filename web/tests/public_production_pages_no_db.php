<?php
declare(strict_types=1);
// No database, no application writes, no mail and no HTTP requests.
require_once __DIR__ . '/../app/PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');
require_once PrismaWebLayout::path('inc/PublicPrismaSummary.php');
require_once PrismaWebLayout::path('inc/PublicContactSubmission.php');
require_once PrismaWebLayout::path('Slideshow.php');

$count = 0;
function check(bool $ok, string $test): void {
    global $count;
    if (!$ok) throw new RuntimeException($test);
    ++$count;
}
$flags = [
    'WEB_ACCREDITATION_DETAIL_ENABLED',
    'WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED',
    'WEB_CATALOG_READ_ONLY_ENABLED',
    'WEB_CONTACT_READ_ONLY_ENABLED',
    'WEB_CONTESTS_READ_ONLY_ENABLED',
    'WEB_DISCOUNT_INFO_ENABLED',
    'WEB_GENERIC_PAGES_ENABLED',
    'WEB_JORNADES_READ_ONLY_ENABLED',
    'WEB_MEETINGS_READ_ONLY_ENABLED',
    'WEB_PEOPLE_LIST_ENABLED',
    'WEB_PROFILES_READ_ONLY_ENABLED',
    'WEB_SUMMER_CATALOG_READ_ONLY_ENABLED',
    'WEB_TUTOR_DETAIL_READ_ONLY_ENABLED',
    'WEB_WORKSHOPS_READ_ONLY_ENABLED',
    'WEB_TASTETS_READ_ONLY_ENABLED',
];
$matrix = [
    ['production', 'www.prisma.cat', '', 'production'],
    ['production', 'prisma.cat', '0', 'production'],
    ['production', 'www.prisma.cat', '1', 'production'],
    ['production', 'web-dev.prisma.cat', '1', null],
    ['production', 'evil.example', '1', null],
    ['development', 'web-dev.prisma.cat', '1', 'preview'],
    ['development', 'web-dev.prisma.cat', '0', null],
    ['development', 'www.prisma.cat', '1', null],
    ['preproduction', 'web-pre.prisma.cat', '1', 'preview'],
    ['preproduction', 'web-pre.prisma.cat', '0', null],
    ['preproduction', 'www.prisma.cat', '1', null],
    ['test', 'www.prisma.cat', '1', null],
];
foreach ($flags as $flag) {
    foreach ($matrix as [$env, $host, $value, $expected]) {
        putenv('SIF_ENV=' . $env);
        $_SERVER['HTTP_HOST'] = $host;
        putenv($flag . '=' . $value);
        check(PublicReadOnlyRouteUri::configuredAudience($flag) === $expected, "$flag/$env/$host/$value");
    }
}
putenv('SIF_ENV=production');
$_SERVER['HTTP_HOST'] = 'www.prisma.cat';
foreach (['catalog','cdd','profile','tastet'] as $scope) {
    PublicPrismaSummary::assertAllowed($scope);
    ++$count;
}
$_SERVER['HTTP_HOST'] = 'web-pre.prisma.cat';
try { PublicPrismaSummary::assertAllowed('profile'); throw new LogicException('unsafe summary'); }
catch (RuntimeException $error) { check($error->getMessage() === 'WEB_SUMMARY_NOT_READY', 'summary wrong host'); }
$_SERVER['HTTP_HOST'] = 'www.prisma.cat';
putenv('WEB_CONTACT_FORM_ENABLED=0');
check(!PublicContactSubmission::available(), 'production contact POST independent flag');
putenv('WEB_CONTACT_FORM_ENABLED=1');
check(PublicContactSubmission::available(), 'production contact POST opt-in');
$_SERVER['HTTP_HOST'] = 'elsewhere.invalid';
check(!PublicContactSubmission::available(), 'contact wrong host');
check(PublicReadOnlyRouteUri::path('/qui-som?utm_source=abc') === '/qui-som', 'UTM canonical route');
check(PublicReadOnlyRouteUri::path('/qui-som?token=abc') === null, 'token not promoted');
$marker = '<meta name="robots" content="noindex,nofollow,noarchive">';
$html = '<html><head>' . $marker . '</head><body>' . $marker . '</body></html>';
$out = PublicPrismaShell::productionMarkup($html, '/qui-som/');
check(str_contains($out, '<link rel="canonical" href="https://www.prisma.cat/qui-som">'), 'production canonical');
check(substr_count($out, $marker) === 1, 'body untouched');
try { PublicPrismaShell::productionMarkup($html, '//evil.example'); throw new LogicException('unsafe canonical'); }
catch (RuntimeException $error) { check($error->getMessage() === 'WEB_PUBLIC_CANONICAL_INVALID', 'unsafe canonical denied'); }
try { PublicPrismaShell::productionMarkup('<html><head></head></html>', '/qui-som'); throw new LogicException('missing marker'); }
catch (RuntimeException $error) { check($error->getMessage() === 'WEB_PUBLIC_PREVIEW_META_INVALID', 'missing marker denied'); }
$method = new ReflectionMethod(Slideshow::class, 'orderIds');
check($method->invoke(null, []) === [], 'empty slideshow');
check($method->invoke(null, [[1,0]]) === [1], 'single slider');
for ($i=0; $i<30; ++$i) {
    $ordered = $method->invoke(null, [[1,0],[2,0],[3,1],[4,2],[5,2]]);
    $first = array_slice($ordered,0,2); sort($first);
    $last = array_slice($ordered,3); sort($last);
    check($first === [1,2] && $ordered[2] === 3 && $last === [4,5], 'group order and all IDs');
}
$empty = (new ReflectionClass(Slideshow::class))->newInstanceWithoutConstructor();
$property = new ReflectionProperty(Slideshow::class, 'nElements');
$property->setValue($empty, 0);
check($empty->mostrarSlideShow() === '', 'safe empty HTML');
$root = dirname(__DIR__);
check(PrismaWebLayout::path('ajax/mostrar_slideshow.php') === $root . '/public/ajax/mostrar_slideshow.php', 'canonical AJAX physical path');
check(PrismaWebLayout::path('ajax/mostrar_punts_forts.php') === $root . '/public/ajax/mostrar_punts_forts.php', 'canonical points AJAX path');
check(PrismaWebLayout::path('Slideshow.php') === $root . '/app/Slideshow.php', 'canonical class path');
echo "Public WEB production policy, SEO and slider: $count PASS\n";
