<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/PublicAccreditationDetailPage.php';

function profileDetailAssert(bool $condition, string $label): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
}
function profileDetailReject(callable $render, string $label): void {
    try {
        $render();
    } catch (RuntimeException $error) {
        return;
    }
    fwrite(STDERR, "FAIL: invalid $label accepted\n");
    exit(1);
}

$rows = [
    [2, 'Diversitat & escola', 'Educació <especial>', 'diversitat',
        '2026/2027', 'Introducció <IA>', 30, '10', 2026, 'GTAF-2026-A'],
    [2, 'Diversitat & escola', 'Educació <especial>', 'diversitat',
        '2026/2027', 'Introducció <IA>', 30, '10', 2026, 'GTAF-2026-A'],
    [2, 'Diversitat & escola', 'Educació <especial>', 'diversitat',
        '2025/2026', 'Edició anterior', 25, '4', 2025, 'GTAF-2025-B'],
    [7, 'Metodologies', 'Educació', 'metodes',
        '2024/2025', 'Edició subvencionada', 40, '01', 2025, 'SUBV-X'],
];

$html = PublicAccreditationDetailPage::renderOriginalProfileContent(
    'Curs <professional> & educació', '/cursos/creacio-materials-pedagogics-inteligencia-artificial',
    $rows, 2026
);
profileDetailAssert(str_contains($html, 'Curs &lt;professional&gt; &amp; educació'), 'HTML title escaped');
profileDetailAssert(str_contains($html, 'Perfil: Diversitat &amp; escola'), 'original profile heading');
profileDetailAssert(str_contains($html, 'Educació &lt;especial&gt;'), 'department escaped');
profileDetailAssert(str_contains($html, 'GTAF-2026-A'), 'original GTAF code');
profileDetailAssert(str_contains($html, 'SUBV-X'), 'subsidised original profile data');
profileDetailAssert(str_contains($html, 'Títol activitat'), 'original edition table headings');
profileDetailAssert(str_contains($html, 'Hores</th>'), 'original hours column');
profileDetailAssert(substr_count($html, 'GTAF-2026-A') === 1, 'duplicate GTAF removed');
profileDetailAssert(substr_count($html, 'Curs de l&#39;activitat:') === 3, 'year accordions');
profileDetailAssert(str_contains($html, 'class="panel-collapse collapse show"'), 'current year open');
profileDetailAssert(str_contains($html, 'data-toggle="collapse"'), 'interactive Bootstrap accordion');

profileDetailAssert(str_contains($html, '<button type="button" class="panel-heading collapsed"'),
    'the original collapsed state belongs to the heading trigger');
profileDetailAssert(str_contains($html, 'class="panel-heading " data-toggle="collapse"'),
    'expanded heading receives the same original CSS state');
profileDetailAssert(!str_contains($html, 'class="panel-title w-100 text-left collapsed"'),
    'old nested-state mismatch is not present');
profileDetailAssert(str_contains($html, '<span class="panel-title">'),
    'original title typography retained with semantic button');
profileDetailAssert(str_contains($html, 'prisma-container prisma-perfil-detall'),
    'detail styles scoped without changing CDD or global chrome');
profileDetailAssert(str_contains($html, 'class="table-responsive" tabindex="0"'),
    'wide table remains keyboard-scrollable on mobile');
profileDetailAssert(str_contains($html, '/css1619773569/perfil.min.css?ver=2.3'),
    'scoped visual fix receives fresh cache version');
profileDetailAssert(str_contains($html, '<div class="mostrar-perfils-professionals mt-4">'),
    'return navigation aligned inside content container');

profileDetailAssert(str_contains($html, '/css1619773569/perfil.min.css'), 'original profile stylesheet');
profileDetailAssert(str_contains($html, '/perfils-professionals/'), 'back link to profiles');
profileDetailAssert(str_contains($html, '/cursos/creacio-materials-pedagogics-inteligencia-artificial'), 'course stays local');
profileDetailAssert(!str_contains($html, '<script') && !str_contains($html, '<form'), 'rendering is read-only');

$empty = PublicAccreditationDetailPage::renderOriginalProfileContent(
    'Curs sense dades', '/cursos/curs-sense-dades', [], 2026
);
profileDetailAssert(str_contains($empty, 'No hi ha edicions acreditades publicades'),
    'missing migrated profile data is explicit');

profileDetailReject(static fn() => PublicAccreditationDetailPage::renderOriginalProfileContent(
    'Curs', 'https://www.prisma.cat/cursos/curs', $rows), 'off-origin course');
profileDetailReject(static fn() => PublicAccreditationDetailPage::renderOriginalProfileContent(
    'Curs', '/cursos/curs', [[1, '<script>', '', 'metodes',
        '2026/2027', '', 10, '10', 2026, 'A']]), 'empty edition title');
profileDetailReject(static fn() => PublicAccreditationDetailPage::renderOriginalProfileContent(
    'Curs', '/cursos/curs', [[1, 'Perfil', '', 'metodes',
        '2026/2027', 'Activitat', 20, '99', 2026, 'A']]), 'invalid month');

echo "Original professional profile detail renderer PASS (no DB/network)\n";
