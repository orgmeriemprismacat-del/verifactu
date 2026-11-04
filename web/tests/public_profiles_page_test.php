<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicProfilesReadOnlyPage.php';

function profileAssert(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}
function profileReject(array $rows): void {
    try {
        PublicProfilesReadOnlyPage::renderContent($rows);
    } catch (RuntimeException $e) { return; }
    fwrite(STDERR, "FAIL: invalid profile rows accepted\n");
    exit(1);
}
$rows = [
 ['2026/2027', 1, 'Infantil & Primària', 100, 'Curs <prova>', '/cursos/curs-prova'],
 ['2026/2027', 2, 'Secundària', 80, 'Segon curs', '/cursos/segon-curs'],
 ['2025/2026', 3, 'Altres', 70, 'Tercer curs', '/cursos/tercer-curs'],
];
$html = PublicProfilesReadOnlyPage::renderContent($rows);
profileAssert(str_contains($html, 'Infantil &amp; Primària'), 'escape profile');
profileAssert(str_contains($html, 'Curs &lt;prova&gt;'), 'escape title');
profileAssert(str_contains($html, '/cursos/segon-curs'), 'local links');
profileAssert(substr_count($html, 'Curs escolar') === 2, 'two school year sections');
profileAssert(!str_contains($html, '<script') && !str_contains($html, '<form'), 'no scripts/forms');
profileAssert(!str_contains($html, 'https://'), 'no third parties');
$transitionalRows = [
 ['2026/2027', 1, 'Atenció a la diversitat', 80, 'Curs reconegut', '/cursos/atencio', 'ACREDITAT'],
 ['2026/2027', 7, 'Competència digital docent', 70, 'Curs pendent', '/cursos/digital', 'PENDENT'],
 ['2026/2027', 1, 'Atenció a la diversitat', 80, 'Curs reconegut', '/cursos/atencio', 'PENDENT'],
];
$transitionalHtml = PublicProfilesReadOnlyPage::renderContent($transitionalRows);
profileAssert(substr_count($transitionalHtml, 'Pendent d’acreditació') === 2,
    'pending profiles appear with explicit pending status even with current approval');
profileAssert(str_contains($transitionalHtml, 'Curs reconegut')
    && str_contains($transitionalHtml, 'Curs pendent'), 'mixed current and pending courses');
profileAssert(substr_count($transitionalHtml, '/cursos/atencio') === 2,
    'same profile can have both statuses across editions without data-loss');
profileReject([['2026/2027', 7, 'Digital', 70, 'Test', '/cursos/test', 'UNVERIFIED']]);

profileReject([]);
profileReject([['2026/2027', 1, 'Infantil', 100, 'Fals', 'https://evil.example/test']]);
profileReject([['2026/2027', 1, '', 100, 'Títol', '/cursos/valid']]);
profileReject([['2026/2027', 1, 'Perfil', -1, 'Títol', '/cursos/valid']]);
profileReject([$rows[0], $rows[0]]);
profileReject(array_fill(0, 201, $rows[0]));
echo "Public profiles read-only pure renderer PASS (no DB/network)\n";
