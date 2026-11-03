<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicTastetsReadOnlyPage.php';
if (class_exists('PublicPrismaSummary', false)) {
    fwrite(STDERR, "FAIL: tastets must not load PublicPrismaSummary.php\n");
    exit(1);
}

function assertTastet(bool $value, string $message): void
{
    if (!$value) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}
$row = [
    'Tastet d\'educació digital', '/tastets/tastet-educacio-digital',
    ['Descripció de prova amb <script>alert(1)</script> i <strong>format</strong>'],
    ['Aquesta és la presentació del tastet'],
    'CURS-123',
    'https://www.prisma.cat/img_cursos/tastet-educacio.jpg', 'Imatge del tastet', '3',
    '/img_cursos/tastet-educacio-gran.jpg', 'Imatge de portada', '4',
    'Curs d\'educació digital', '/cursos/educacio-digital',
    '', '', '',
    ['Infantil', 'Primària'],
];
$html = PublicTastetsReadOnlyPage::renderList(
    [$row], ['/img/tastets.jpg', 'Portada de tastets', '12']
);
foreach (['Càpsules d’aprenentatge', 'GRATUÏT', 'cnt-tastets', 'cnt-tastet',
    'seccio1', 'seccio2', 'info-banner', 'Més informació',
    '/css1619773569/tastets.min.css', '/css1619773569/blocTastet.min.css',
    '/img_cursos/tastet-educacio.jpg?ver=3', '/img/tastets.jpg?ver=12',
    'Infantil | Primària', '/cursos/educacio-digital'] as $expected) {
    assertTastet(str_contains($html, $expected), "original missing: {$expected}");
}
assertTastet(!str_contains($html, '<script>'), 'HTML from textos may not execute');
assertTastet(!str_contains($html, 'alert(1)'), 'script body excluded from editorial HTML');
if (class_exists(DOMDocument::class)) {
    assertTastet(str_contains($html, '<strong>format</strong>'), 'preserve allowed editorial formatting');
}
foreach (['tastets.min.css', 'blocTastet.min.css', 'tastet.min.css'] as $sheet) {
    $current = dirname(__DIR__) . '/public/css1619773569/' . $sheet;
    $original = dirname(__DIR__, 2) . '/original/web/css1619773569/' . $sheet;
    assertTastet(is_file($current), 'missing original CSS in WEB package: ' . $sheet);
    if (is_file($original)) {
        assertTastet(hash_file('sha256', $current) === hash_file('sha256', $original),
            'CSS must match the original: ' . $sheet);
    }
}

assertTastet(!str_contains($html, 'https://www.prisma.cat'), 'no WWW resource URLs');
assertTastet(!str_contains($html, '<form'), 'no unapproved enrollment/mailing forms');
assertTastet(strpos($html, '/css1619773569/estructura.min.css') < strpos($html, '/css1619773569/tastets.min.css'),
    'shared structure CSS must load before original page CSS');
assertTastet(substr_count($html, '<header>') === 1, 'single shared shell header slot');
assertTastet(substr_count($html, '<footer') === 1, 'single footer slot');
$detail = PublicTastetsReadOnlyPage::renderDetail($row);
foreach (['Presentació', 'GRATUÏT!', 'Veure tots els tastets',
    'Inscripció gratuïta al tastet', 'disabled', 'Curs original del tastet',
    '/css1619773569/tastet.min.css'] as $expected) {
    assertTastet(str_contains($detail, $expected), "detail missing: {$expected}");
}
assertTastet(!str_contains($detail, 'https://www.prisma.cat'), 'detail stays on WEB host');
assertTastet(!str_contains($detail, '<form'), 'no active enrollment form');
$unsafe = $row;
$unsafe[5] = 'https://evil.example/hack.jpg';
$unsafe[8] = 'javascript:alert(1)';
$bad = PublicTastetsReadOnlyPage::renderList([$unsafe]);
assertTastet(!str_contains($bad, 'evil.example'), 'external image rejected');
assertTastet(!str_contains($bad, 'javascript:'), 'script URL rejected');

echo "Original tastets layout and read-only safety PASS (pure render, no DB)\n";
