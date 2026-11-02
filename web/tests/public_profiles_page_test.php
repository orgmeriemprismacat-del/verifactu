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
profileReject([]);
profileReject([['2026/2027', 1, 'Infantil', 100, 'Fals', 'https://evil.example/test']]);
profileReject([['2026/2027', 1, '', 100, 'Títol', '/cursos/valid']]);
profileReject([['2026/2027', 1, 'Perfil', -1, 'Títol', '/cursos/valid']]);
profileReject([$rows[0], $rows[0]]);
profileReject(array_fill(0, 201, $rows[0]));
echo "Public profiles read-only pure renderer PASS (no DB/network)\n";
