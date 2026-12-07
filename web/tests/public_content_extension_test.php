<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicSummerCatalogPage.php';
require_once dirname(__DIR__) . '/app/inc/PublicContestsReadOnlyPage.php';
function assertPage(bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
}
function rejectPage(callable $call): void {
    try { $call(); } catch (Throwable $error) {
        if ($error instanceof RuntimeException) return;
        fwrite(STDERR, "FAIL: untyped error\n"); exit(1);
    }
    fwrite(STDERR, "FAIL: invalid input accepted\n"); exit(1);
}
$summer = [
 ['Curs <estiu>', '/cursos/estiu-1', 2027, '07'],
 ['Un altre & curs', '/cursos/estiu-2', 2027, '08']
];
$summerHtml = PublicSummerCatalogPage::renderContent('exclusive', $summer);
assertPage(str_contains($summerHtml, 'Curs &lt;estiu&gt;'), 'escaped title');
assertPage(str_contains($summerHtml, 'Un altre &amp; curs'), 'escaped ampersand');
assertPage(!str_contains($summerHtml, '<script') && !str_contains($summerHtml, '<form'), 'no scripts/forms');
assertPage(!str_contains($summerHtml, 'https://'), 'no external URLs');
assertPage(str_contains($summerHtml, '07/2027'), 'summer date');
rejectPage(static fn() => PublicSummerCatalogPage::renderContent('exclusive', []));
rejectPage(static fn() => PublicSummerCatalogPage::renderContent('exclusive', [['June','/cursos/juny', 2027,'06']]));
rejectPage(static fn() => PublicSummerCatalogPage::renderContent('summer', [['Evil','https://evil.example',2027,'07']]));
rejectPage(static fn() => PublicSummerCatalogPage::renderContent('summer', [$summer[0],$summer[0]]));
rejectPage(static fn() => PublicSummerCatalogPage::renderContent('other', $summer));

if (!class_exists('DOMDocument')) {
    echo "Seasonal renderer PASS; contests renderer SKIP (ext-dom absent)\n";
    exit(0);
}
$contest = PublicContestsReadOnlyPage::renderContent(
    'Sortejos & promocions',
    '<p>Informació pública</p><script>alert(1)</script>',
    [['Sorteig <2025>', '<p>Finalitzat</p>']]
);
assertPage(str_contains($contest, 'Sortejos &amp; promocions'), 'contest escaped title');
assertPage(str_contains($contest, 'Sorteig &lt;2025&gt;'), 'contest escaped FAQ');
assertPage(!str_contains($contest, '<script'), 'contest sanitizes dangerous tags');
assertPage(str_contains($contest, '<details>'), 'FAQ accessible');
rejectPage(static fn() => PublicContestsReadOnlyPage::renderContent('', '<p>Text</p>', []));
rejectPage(static fn() => PublicContestsReadOnlyPage::renderContent('Sortejos', '<p>Text</p>', [['', '<p>Resposta</p>']]));
echo "Seasonal and contests pure renderers PASS (no DB/network)\n";
