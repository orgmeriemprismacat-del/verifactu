<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicCatalogReadOnlyPage.php';
function catalogAssert(bool $ok, string $msg): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); }
}
function catalogReject(callable $cb): void {
    try { $cb(); catalogAssert(false, 'unexpected acceptance'); }
    catch (RuntimeException $e) { catalogAssert(
        in_array($e->getMessage(), ['WEB_CATALOG_ROW_INVALID','WEB_CATALOG_ROWS_INVALID'], true),
        'exact typed rejection'
    ); }
}
catalogAssert(PublicCatalogReadOnlyPage::schoolYears(2026, 10) ===
    ['2026/2027','2025/2026'], 'October academic years');
catalogAssert(PublicCatalogReadOnlyPage::schoolYears(2026, 2) ===
    ['2025/2026','2024/2025'], 'February academic years');
$good = [['Curs <segur>', '/cursos/curs-segur', '2026/2027']];
$html = PublicCatalogReadOnlyPage::renderCourses($good);
catalogAssert(str_contains($html, 'Curs &lt;segur&gt;'), 'HTML title escaped');
catalogAssert(str_contains($html, 'href="/cursos/curs-segur"'), 'only local course links');
foreach (['https://www.prisma.cat/cursos/one', '//evil/cursos/one',
    '/pagament/legacy', '/cursos/../../private', '/cursos/curs?key=1',
    '/cursos/%2Fadmin', '/cursos/'] as $bad) {
    catalogReject(static fn() => PublicCatalogReadOnlyPage::renderCourses(
        [['A',$bad,'2026/2027']]
    ));
}
catalogReject(static fn() => PublicCatalogReadOnlyPage::renderCourses([]));
catalogReject(static fn() => PublicCatalogReadOnlyPage::renderCourses([
    ['A','/cursos/one','2026/2027'],
    ['B','/cursos/one','2026/2027'],
]));
echo "Public catalog pure render and link guards PASS (no DB/network)\n";
