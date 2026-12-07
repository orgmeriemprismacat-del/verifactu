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
    [17, 'Com funciona?', '<p>Correcte</p><script>alert(1)</script><a href="javascript:alert(1)">No</a>'],
    [42, 'Una altra pregunta?', '<p>Resposta</p>'],
]);
requireTrue(str_contains($faq, '<div class="panel-group" id="accordion"'), 'original accordion container');
requireTrue(str_contains($faq, '<div class="panel panel-default">'), 'original visual panel classes');
requireTrue(str_contains($faq, '<h2 class="panel-title">Com funciona?</h2>'), 'original panel heading');
requireTrue(str_contains($faq, 'id="heading17"') && str_contains($faq, 'id="collapse17"'), 'original DB IDs preserved');
requireTrue(str_contains($faq, 'data-toggle="collapse" data-target="#collapse17"'), 'Bootstrap 4 toggle');
requireTrue(str_contains($faq, 'aria-controls="collapse17"') && str_contains($faq, 'tabindex="0"'), 'keyboard-accessible toggle');
requireTrue(str_contains($faq, '<div class="panel-body">'), 'original answer panel');
requireTrue(!str_contains($faq, '<details>') && !str_contains($faq, '<summary>'), 'no substitute FAQ widget');
requireTrue(!str_contains($faq, '<section') && !str_contains($faq, '<h2>Preguntes freqüents</h2>'), 'do not duplicate CMS heading');
requireTrue(str_contains($faq, 'Correcte'), 'nonactive content kept');
requireTrue(!str_contains($faq, '<script'), 'active element removed');
requireTrue(!str_contains($faq, 'javascript:'), 'active URL removed');
requireReject(
    static fn() => PublicGenericContentSections::renderFaqRows([[17, 'Una', '<p>Resposta</p>'], [17, 'Dues', '<p>Resposta</p>']]),
    'WEB_FAQ_ROW_INVALID'
);
requireReject(
    static fn() => PublicGenericContentSections::renderFaqRows([]),
    'WEB_FAQ_ROWS_INVALID'
);
echo "PASS: generic WEB FAQ/FISS read-only rendering; no MySQL or network\n";
