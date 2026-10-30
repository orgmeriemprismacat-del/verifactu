<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/PublicGenericContentPage.php';
require_once dirname(__DIR__) . '/app/inc/PublicGenericContentSections.php';

function requireTrue(bool $condition, string $why): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: $why\n");
        exit(1);
    }
}
function requireReject(callable $fn, string $expected): void
{
    try {
        $fn();
        requireTrue(false, "Expected rejection: $expected");
    } catch (RuntimeException $e) {
        requireTrue($e->getMessage() === $expected, "Exact rejection: $expected");
    }
}

$result = PublicGenericContentSections::renderFissRows([
    ['Títol <curs>', '/cursos/curs-segur', '2026-11-01', '30'],
]);
requireTrue(str_contains($result, 'Títol &lt;curs&gt;'), 'title HTML escaped');
requireTrue(str_contains($result, 'href="/cursos/curs-segur"'), 'relative first-party link');
requireTrue(str_contains($result, '30 hores'), 'bounded hours rendered');
foreach ([
    'https://www.prisma.cat/cursos/pagament', '//attacker.example/cursos/x',
    '/pagament/antic', '/cursos/../../private', '/cursos/abc?key=1',
] as $unsafe) {
    requireReject(
        static fn() => PublicGenericContentSections::renderFissRows([['T', $unsafe, '', null]]),
        'WEB_FISS_ROW_INVALID'
    );
}
requireReject(
    static fn() => PublicGenericContentSections::renderFissRows([]),
    'WEB_FISS_ROWS_INVALID'
);
if (!class_exists(DOMDocument::class)) {
    fwrite(STDERR, "SKIP: FAQ sanitizer runtime requires ext-dom; FISS pure tests passed\n");
    exit(2);
}
$faq = PublicGenericContentSections::renderFaqRows([
    ['Com funciona?', '<p>Correcte</p><script>alert(1)</script><a href="javascript:alert(1)">No</a>'],
]);
requireTrue(str_contains($faq, '<details><summary>'), 'native accessible FAQ');
requireTrue(str_contains($faq, 'Correcte'), 'nonactive content kept');
requireTrue(!str_contains($faq, '<script'), 'active element removed');
requireTrue(!str_contains($faq, 'javascript:'), 'active URL removed');
requireReject(
    static fn() => PublicGenericContentSections::renderFaqRows([]),
    'WEB_FAQ_ROWS_INVALID'
);
echo "PASS: generic WEB FAQ/FISS read-only rendering; no MySQL or network\n";
