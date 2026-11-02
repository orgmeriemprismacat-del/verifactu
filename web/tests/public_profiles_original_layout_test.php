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
];
$rows = [
    ['2026/2027', 1, 'Perfil & formació', 100, 'Curs <prova>', '/cursos/prova', 'ACREDITAT'],
    ['2026/2027', 1, 'Perfil & formació', 100, 'Segon curs', '/cursos/segon', 'PENDENT'],
    ['2025/2026', 2, 'Perfil B', 80, 'Tercer curs', '/cursos/tercer', 'ACREDITAT'],
];
$faq = [[3, 'Com s’acredita?', '<p>Amb <strong>hores</strong></p>']];
$past = [[1, 'Perfil A', 100, 'Curs antic', '/cursos/antic', 30, 2]];
$images = ['/cursos/prova' => ['/img/cursos/prova.jpg', 'Caràtula del curs']];
$html = PublicProfilesOriginalLayout::compose($cms, $rows, $faq, $past, $images);
checkProfiles(str_contains($html, 'Text del CMS'), 'CMS text');
checkProfiles(str_contains($html, 'Curs &lt;prova&gt;'), 'HTML escape');
checkProfiles(str_contains($html, 'Perfil &amp; formació'), 'profile escape');
checkProfiles(str_contains($html, 'Pendent d’acreditació'), 'pending status');
checkProfiles(str_contains($html, '/img/cursos/prova.jpg'), 'profile images');
checkProfiles(str_contains($html, '/css1619773569/perfils.min.css'), 'original styles');
checkProfiles(str_contains($html, 'data-toggle="collapse"'), 'original accordion');
checkProfiles(str_contains($html, '/perfils-professionals/antic'), 'historical link');
checkProfiles(str_contains($html, 'Darrera actualització:'), 'modified CMS date');
checkProfiles(substr_count($html, 'id="perfils"') === 1, 'single course target');
checkProfiles(str_contains($html, '<main id="contingut_perfils"'), 'single main target');
checkProfiles(!str_contains($html, 'https://www.prisma.cat'), 'local asset origin');
$failed = false;
try {
    PublicProfilesOriginalLayout::renderProfiles(
        [['2026/2027', 1, 'Perfil', 10, 'X', 'https://evil.example/cursos/x', 'ACREDITAT']]
    );
} catch (RuntimeException $e) { $failed = true; }
checkProfiles($failed, 'external course URLs rejected');
echo "WEB profiles CMS and layout fixture PASS (no DB/network)\n";
