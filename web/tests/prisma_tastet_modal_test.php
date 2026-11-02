<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PrismaTastetModal.php';

function previewAssert(bool $ok, string $detail): void
{
    if (!$ok) { fwrite(STDERR, "FAIL tastet modal: {$detail}\n"); exit(1); }
}
$base = [
    'code' => 'acre', 'title' => 'Prova <curs> "nou"',
    'description' => '<p>Primer <strong>fragment</strong></p><script>bad()</script>',
    'poster' => 'https://www.prisma.cat/img/cursos/acre.jpg?ver=5',
    'posterAlt' => 'Foto "segura"', 'videoId' => 'abcDEF123_-',
    'moreUrl' => 'https://www.prisma.cat/cursos/acre',
    'metadata' => [
        ['label' => 'Durada', 'value' => '30 hores'],
        ['label' => 'Nivell', 'value' => 'Iniciació'],
    ],
    'actions' => [
        ['label' => 'Inscripció', 'url' => '/inscripcions/acre'],
    ],
];
$course = PrismaTastetModal::render($base);
previewAssert(str_contains($course, 'id="veure_tastet_acre"'), 'legacy modal ID');
previewAssert(str_contains($course, 'class="veure-tastet modal fade prisma-tastet-modal"'), 'single controller contract');
previewAssert(str_contains($course, 'data-video-id="abcDEF123_-"'), 'deferred video code');
previewAssert(str_contains($course, 'src="/img/cursos/acre.jpg?ver=5"'), 'safe local poster');
previewAssert(str_contains($course, 'href="/cursos/acre"'), 'same-origin full course URL');
previewAssert(str_contains($course, 'href="/inscripcions/acre"'), 'legacy action');
previewAssert(str_contains($course, 'Prova &lt;curs&gt; &quot;nou&quot;'), 'title escaped');
previewAssert(!str_contains($course, '<script'), 'description strips active HTML');
previewAssert(!str_contains($course, '<iframe'), 'no iframe before explicit play');
previewAssert(!str_contains($course, 'onclick='), 'no inline navigation');

$cdd = PrismaTastetModal::render(array_replace($base, [
    'context' => 'cdd', 'code' => 'ACRE', 'actions' => [],
]));
previewAssert(str_contains($cdd, 'id="veure_tastet_cdd_ACRE"'), 'CDD modal ID is distinct');
previewAssert(!str_contains($cdd, '/inscripcions/'), 'CDD preview never adds enrollment');
previewAssert(!str_contains($cdd, '/regal/'), 'CDD preview never adds gift checkout');

$blocked = PrismaTastetModal::render(array_replace($base, [
    'poster' => 'https://evil.invalid/track.jpg',
    'moreUrl' => 'javascript:alert(1)',
    'actions' => [['url' => '//evil.invalid/inscripcions', 'label' => 'Unsafe']],
]));
previewAssert(!str_contains($blocked, 'evil.invalid'), 'external resources denied');
previewAssert(!str_contains($blocked, 'javascript:'), 'javascript URL denied');
previewAssert(!str_contains($blocked, 'href="//'), 'protocol-relative action denied');

try {
    PrismaTastetModal::render(array_replace($base, ['code' => '<script>']));
    previewAssert(false, 'invalid identifier accepted');
} catch (InvalidArgumentException $error) {
    previewAssert($error->getMessage() === 'WEB_TASTET_INVALID_CODE', 'invalid identifier rejected');
}
echo "Shared tastet modal renderer regressions PASS (pure PHP, no DB)\n";
