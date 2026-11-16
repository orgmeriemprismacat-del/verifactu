<?php
declare(strict_types=1);

/**
 * UC-015 · PACK payment view must render from the enrolled edition, without
 * triggering current catalog Curs/Info or DB calls. Run: php sif/tests/run-pay-pack-enrolled-snapshot-no-db.php
 * No real HTTP, MySQL, Redsys, SIF, invoice, SMTP, token, or fiscal operation.
 */
$root = dirname(__DIR__, 2);
putenv('SIF_ENV=development');
require_once $root . '/web/app/PagamentGrupAutomatic.php';

$checks = 0;
$ok = static function (bool $value, string $why) use (&$checks): void {
    if (!$value) throw new RuntimeException('PACK edition snapshot test: ' . $why);
    ++$checks;
};
$method = new ReflectionMethod(PagamentGrupAutomatic::class, 'renderPackEnrolledEdition');
$base = [
    'title' => 'Curs <prova> & educació',
    'start' => '2026-11-01',
    'end' => '2026-11-11',
    'url' => '/curs/test',
];
$html = $method->invoke(null, $base);
$ok(is_string($html), 'renderer returns HTML');
$ok(str_contains($html, '&lt;prova&gt; &amp; educació') && !str_contains($html, '<prova>'),
    'course title escaped');
$ok(str_contains($html, "href='https://web-dev.prisma.cat/curs/test'"),
    'links resolve to WEB-DEV, never PAY or production');
$ok(str_contains($html, "del dia 1 de novembre del 2026 a l'11 de novembre del 2026"),
    'enrollment dates and Catalan article remain visible');

$unsafe = $base;
$unsafe['url'] = '//other.example/steal';
$invalidHost = $method->invoke(null, $unsafe);
$ok(str_contains($invalidHost, '<strong>') && !str_contains($invalidHost, 'href='),
    'scheme-relative URL cannot become a link');

$unsafe['url'] = '/url amb espai';
$invalidPath = $method->invoke(null, $unsafe);
$ok(str_contains($invalidPath, '<strong>') && !str_contains($invalidPath, 'href='),
    'invalid relative path never blocks payment presentation');

$invalid = $base;
$invalid['end'] = '2026-02-31';
try {
    $method->invoke(null, $invalid);
    throw new RuntimeException('invalid date wrongly accepted');
} catch (RuntimeException $e) {
    $ok($e->getMessage() === 'PACK_VIEW_EDITION_METADATA_INVALID',
        'invalid edition date is rejected with a safe code');
}

$invalid = $base;
$invalid['title'] = '';
try {
    $method->invoke(null, $invalid);
    throw new RuntimeException('empty title wrongly accepted');
} catch (RuntimeException $e) {
    $ok($e->getMessage() === 'PACK_VIEW_EDITION_METADATA_INVALID',
        'missing title cannot be displayed as another course');
}

$read = static function (string $path): string {
    $data = file_get_contents($path);
    if (!is_string($data)) throw new RuntimeException('Source file unavailable');
    return $data;
};
$manifest = json_decode($read($root . '/sif/private/checkout-release/release-manifest.json'),
    true, 512, JSON_THROW_ON_ERROR);
foreach ([
    'PagamentGrupAutomatic.php' => 'web/app/PagamentGrupAutomatic.php',
    'ajax/mostrar_pagina_pagament_grup_automatic.php'
        => 'web/public/ajax/mostrar_pagina_pagament_grup_automatic.php',
    'ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php'
        => 'web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php',
] as $private => $canonical) {
    $web = $read($root . '/' . $canonical);
    $mirror = $read($root . '/sif/private/checkout-release/' . $private);
    $rows = array_values(array_filter($manifest['files'] ?? [],
        static fn(array $row): bool => ($row['path'] ?? '') === $private));
    $ok($web === $mirror, 'WEB/PAY mirror identical: ' . $private);
    $ok(count($rows) === 1
        && hash_equals($rows[0]['sha256'], hash('sha256', $mirror)),
        'private checkout manifest matches: ' . $private);
}
$source = $read($root . '/web/app/PagamentGrupAutomatic.php');
$ok(!str_contains($source, 'new EdicioPack('),
    'PACK display no longer instantiates edition with dynamic current Curs');
$ok(!str_contains($source, '$this->edicions[$cnt]->setInfo()'),
    'checkout never calls legacy Info');
$ok(str_contains($source, '$stmtInfoCurs->num_rows !== 1')
    && str_contains($source, '$stmtInfoCurs->free_result()'),
    'unique enrolled edition and prepared-statement draining enforced');
$ok(str_contains($source, 'self::assertDisplayBalance($totalPag, $pagament)'),
    'display debt validation unchanged');
$ok(str_contains($source, 'c.PUBLIC=1') && str_contains($source, "c.ESTAT!='0'"),
    'original public edition guard preserved');
$ok(str_contains($source, "$this->tipusInsc === 'P'"),
    'PACK-specific read-only title path exists');
echo 'PACK enrolled snapshot: ' . $checks . ' PASS (no DB/HTTP/TPV)' . PHP_EOL;
