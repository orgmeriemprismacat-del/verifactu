<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicProfilesOriginalLayout.php';

function checkProfiles(bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL $message\n"); exit(1); }
}
$cms = [
    'content' => '<div class="container"><h1>Perfils professionals</h1>' .
        '<p id="intro">Text del CMS</p><div id="perfils"></div><div id="accord"></div>' .
        '<div id="cursos-perfil-anteriors"></div><div id="modificacio"></div></div>',
    'modified' => '2026-11-02 10:00:00',
    'title' => '', 'name' => 'Perfils professionals',
    'year_deadline' => '',
];
$rows = [
    ['2026/2027', 1, 'Perfil & formació', 100, 'Curs <prova>', '/cursos/prova', 'ACREDITAT'],
    ['2026/2027', 1, 'Perfil & formació', 100, 'Curs <prova>', '/cursos/prova', 'PENDENT'],
    ['2026/2027', 2, 'Perfil de biblioteca', 80, 'Segon curs', '/cursos/segon', 'PENDENT'],
    ['2025/2026', 3, 'Perfil anterior', 70, 'Tercer curs', '/cursos/tercer', 'ACREDITAT'],
];
$faq = [[3, 'Com s’acredita?', '<p>Amb <strong>hores</strong></p>']];
$past = [[1, 'Perfil A', 100, 'Curs antic', '/cursos/antic', 30, 2]];
$cards = [
    '__profile_short_names' => [1 => 'DIVERSITAT', 2 => 'BIBLIOTECA'],
    '2026/2027|/cursos/prova' => [
        'code' => 'PROVA', 'hours' => 40, 'cdd' => true,
        'image' => '/img/cursos/prova.jpg', 'alt' => 'Caràtula del curs',
        'levels' => ['Infantil', 'Primària'],
    ],
    '2026/2027|/cursos/segon' => [
        'code' => 'SEGON', 'hours' => 30, 'cdd' => false,
        'image' => null, 'alt' => '', 'levels' => [],
    ],
];
$html = PublicProfilesOriginalLayout::compose($cms, $rows, $faq, $past, $cards);
checkProfiles(str_contains($html, 'Text del CMS'), 'original CMS content');
checkProfiles(str_contains($html, 'Curs &lt;prova&gt;'), 'course title escaping');
checkProfiles(str_contains($html, 'Perfil &amp; formació'), 'profile escaping');
checkProfiles(str_contains($html, 'Acreditat i pendent segons l’edició'), 'mixed edition status');
checkProfiles(str_contains($html, 'Pendent d’acreditació'), 'pending profile');
checkProfiles(substr_count($html, 'class="curs-perfil-container') === 2, 'mixed statuses one card');
checkProfiles(str_contains($html, '/img/cursos/prova.jpg'), 'same-origin original cover');
checkProfiles(str_contains($html, '40 h') && str_contains($html, 'Infantil') &&
    str_contains($html, 'Primària'), 'real edition hours and levels');
checkProfiles(str_contains($html, 'perfil-curs') && str_contains($html, 'curs-perfil-container') &&
    str_contains($html, 'prisma-perfil-overlay') &&
    str_contains($html, 'cnt-icona-titol'), 'original visual classes');
checkProfiles(str_contains($html, 'class="diversitat"'), 'profile color');
checkProfiles((str_contains($html, 'Mostra&#39;n un tastet') ||
    str_contains($html, "Mostra'n un tastet")) &&
    str_contains($html, 'data-codi="PROVA"'), 'shared tastet trigger');
checkProfiles(str_contains($html, '/js1619773569/prisma-resum.js') &&
    str_contains($html, '/js1619773569/prisma-perfils.js'), 'script dependencies');
checkProfiles(str_contains($html, '/css1619773569/perfils.min.css'), 'original styles');
checkProfiles(str_contains($html, '/css1619773569/prisma-resum.css'), 'shared summary stylesheet');
checkProfiles(str_contains($html, 'data-toggle="collapse"') &&
    str_contains($html, 'aria-expanded="false"'), 'original collapsed FAQ');
checkProfiles(str_contains($html, '/perfils-professionals/antic'), 'historical route');
checkProfiles(str_contains($html, 'Darrera actualització:'), 'original CMS modified date');
checkProfiles(substr_count($html, 'id="perfils"') === 1, 'unique original courses slot');
checkProfiles(str_contains($html, '<main id="contingut_perfils"'), 'main content');
checkProfiles(substr_count($html, '<header') === 1, 'single shell header');
checkProfiles(!str_contains($html, 'https://www.prisma.cat'), 'same-origin assets');

$november = new DateTimeImmutable('2026-11-02 12:00:00', new DateTimeZone('Europe/Madrid'));
$june = new DateTimeImmutable('2026-06-30 12:00:00', new DateTimeZone('Europe/Madrid'));
checkProfiles(count(PublicProfilesOriginalLayout::visibleYears($rows, '', $november)) === 3,
    'November shows current year only');
checkProfiles(count(PublicProfilesOriginalLayout::visibleYears($rows, '', $june)) === 4,
    'June allows previous year');
checkProfiles(count(PublicProfilesOriginalLayout::visibleYears($rows, '2026-12-31', $november)) === 4,
    'date-param previous-year extension');
checkProfiles(count(PublicProfilesOriginalLayout::visibleYears($rows, '2026-09-30', $november)) === 3,
    'expired deadline hides old year');
checkProfiles(count(PublicProfilesOriginalLayout::visibleYears([$rows[3]], '', $november)) === 1,
    'prior-year fallback only when current completely missing');
checkProfiles(count(PublicProfilesOriginalLayout::visibleYears([$rows[1]], '', $november)) === 1,
    'explicit pending alone preserves current-year visibility');

$failed = false;
try {
    PublicProfilesOriginalLayout::renderProfiles(
        [['2026/2027', 1, 'Perfil', 10, 'X', 'https://evil.example/cursos/x', 'ACREDITAT']]
    );
} catch (RuntimeException $e) { $failed = true; }
checkProfiles($failed, 'external course URLs rejected');

$noSlot = $cms;
$noSlot['content'] = '<div id="accord"></div>';
$recovered = PublicProfilesOriginalLayout::compose($noSlot, $rows, $faq, $past, $cards);
checkProfiles(str_contains($recovered, 'id="perfils"')
    && str_contains($recovered, 'curs-perfil-container'),
    'missing CMS slot keeps safe original course cards visible');
$empty = PublicProfilesOriginalLayout::compose($cms, [], $faq, $past, []);
checkProfiles(str_contains($empty, 'No consten cursos amb perfils registrats'),
    'empty academic feed never invents accredited courses');

// Technical query incidents are internal-only; never print a generic warning
// ahead of valid accredited course cards.
checkProfiles(!str_contains($html, 'Les acreditacions pendents no s’han pogut verificar'),
    'no technical pending-data warning in public HTML');
checkProfiles(str_contains($html, 'Curs &lt;prova&gt;'),
    'confirmed cards remain present when building the public page');

echo "WEB profiles original CMS/cards/FAQ/year policy fixtures PASS (no DB/network)\n";
