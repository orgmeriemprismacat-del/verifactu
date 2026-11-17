<?php

declare(strict_types=1);

/** Offline tests: no DB, no cURL, no SMTP, no AEAT endpoint. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\BatchTwentyPolicy;

$checks = 0;
$ok = static function (bool $value, string $description) use (&$checks): void {
    if (!$value) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    ++$checks;
};
$reject = static function (callable $run, string $description) use ($ok): void {
    try {
        $run();
    } catch (InvalidArgumentException) {
        $ok(true, $description);
        return;
    }
    throw new RuntimeException('Unexpectedly accepted: ' . $description);
};

$one = static function (int $order, string $invoice, string $nif = 'B12345678'): array {
    return [
        'fiscal_order' => $order,
        'aeat' => [
            'type' => 'RegistroAlta',
            'header' => ['ObligadoEmision' => ['NIF' => $nif]],
            'record' => ['IDFactura' => [
                'IDEmisorFactura' => $nif,
                'NumSerieFactura' => $invoice,
                'FechaExpedicionFactura' => '17-11-2026',
            ]],
        ],
    ];
};
$policy = new BatchTwentyPolicy();
$rows = [];
for ($i = 1; $i <= 20; ++$i) {
    $rows[] = $one($i, 'A2026/' . $i);
}
$result = $policy->assertEnvelope($rows);
$ok($result['count'] === 20 && $result['issuer'] === 'B12345678', 'exact 20 allowed');
$ok(count(array_unique($result['keys'])) === 20, 'distinct per-line identities');
$ok($policy->assertEnvelope([$rows[0]])['count'] === 1, 'one eligible is not withheld');
$ok(BatchTwentyPolicy::capacity(0) === 0, 'empty queue creates no request');
$ok(BatchTwentyPolicy::capacity(7) === 7, 'seven eligible send seven');
$ok(BatchTwentyPolicy::capacity(20) === 20, '20 eligible fills package');
$ok(BatchTwentyPolicy::capacity(21) === 20, '21 eligible limited to 20');
$ok(BatchTwentyPolicy::capacity(1000) === 20, 'backlog cannot silently raise cap');
$reject(static fn () => $policy->assertEnvelope([]), 'empty envelope');
$reject(static fn () => $policy->assertEnvelope([...$rows, $one(21, 'A2026/21')]), '21 in envelope');
$reject(static fn () => $policy->assertEnvelope([$rows[1], $rows[0]]), 'out-of-order fiscal identities');
$reject(static fn () => $policy->assertEnvelope([$rows[0], $rows[0]]), 'duplicate fiscal order');
$reject(static fn () => $policy->assertEnvelope([$rows[0], $one(2, 'A2026/1')]), 'duplicate invoice operation');
$reject(static fn () => $policy->assertEnvelope([$rows[0], $one(2, 'A2026/2', 'A99999999')]), 'mixed taxpayers');
$reject(static function () use ($policy, $rows): void {
    $a = [$rows[0], $rows[1]];
    $a[1]['aeat']['header']['Incidencia'] = 'S';
    $policy->assertEnvelope($a);
}, 'mixed SOAP headers');
$reject(static function () use ($policy, $rows): void {
    $a = [$rows[0]];
    $a[0]['aeat']['record']['IDFactura']['IDEmisorFactura'] = 'A99999999';
    $policy->assertEnvelope($a);
}, 'invoice and header issuer mismatch');
$reject(static fn () => BatchTwentyPolicy::capacity(-1), 'negative queue length');
$reject(static function () use ($policy, $rows): void {
    $a = [$rows[0]];
    $a[0]['aeat']['type'] = 'RegistroBorrador';
    $policy->assertEnvelope($a);
}, 'unknown operation type');
$ok(str_contains(
    (string) file_get_contents(dirname(__DIR__) . '/src/Aeat/BatchXmlCodec.php'),
    "validate(\$payload, 'SuministroLR.xsd')"
), 'batch final XSD validation remains required');
$parser = (string) file_get_contents(dirname(__DIR__) . '/src/Aeat/BatchResponseParser.php');
$ok(str_contains($parser, 'responseLines->length !== $contract')
    && str_contains($parser, 'isset($matched[$key])')
    && str_contains($parser, "validate(\$body, 'RespuestaSuministro.xsd')"),
    'response must have exactly the expected unique validated lines');

echo "AEAT batch20 pure policy: {$checks} PASS / 0 FAIL (no DB, SOAP or AEAT)\n";
