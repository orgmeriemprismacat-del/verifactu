<?php

declare(strict_types=1);

/** Pure UC074 AEAT source/issuer identity contract, no database. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordUc074AeatOriginGuard;

$issuer = 'G12345678';
$invoice = ['NUM_VISIBLE' => 'A/000001'];
$valid = [
    'aeat_original' => [
        'type' => 'RegistroAlta',
        'header' => ['ObligadoEmision' => ['NIF' => $issuer]],
        'record' => [
            'IDFactura' => [
                'IDEmisorFactura' => $issuer,
                'NumSerieFactura' => 'A/000001',
                'FechaExpedicionFactura' => '24-10-2026',
            ],
            'SistemaInformatico' => [
                'TipoUsoPosibleSoloVerifactu' => 'S',
                'TipoUsoPosibleMultiOT' => 'N',
                'IndicadorMultiplesOT' => 'N',
            ],
        ],
    ],
];
$cases = [
    'full source bound to SIF original' => [$valid, $invoice, true],
    'missing AEAT source' => [[], $invoice, false],
    'wrong AEAT record type' => [array_replace_recursive($valid, [
        'aeat_original' => ['type' => 'RegistroAnulacion'],
    ]), $invoice, false],
    'no issuer in header' => [array_replace_recursive($valid, [
        'aeat_original' => ['header' => ['ObligadoEmision' => ['NIF' => '']]],
    ]), $invoice, false],
    'issuer mismatch' => [array_replace_recursive($valid, [
        'aeat_original' => ['record' => ['IDFactura' => ['IDEmisorFactura' => 'B99999999']]],
    ]), $invoice, false],
    'invoice number mismatch' => [$valid, ['NUM_VISIBLE' => 'B/000001'], false],
    'missing invoice visible number' => [$valid, [], false],
    // A missing nested identity is built below with unset(), not a
    // recursive array merge (which would keep its original fields).
    'bad issue date' => [array_replace_recursive($valid, [
        'aeat_original' => ['record' => ['IDFactura' => ['FechaExpedicionFactura' => '31-02-2026']]],
    ]), $invoice, false],
    'malformed issue date with NUL' => [array_replace_recursive($valid, [
        'aeat_original' => ['record' => ['IDFactura' => ['FechaExpedicionFactura' => "24-10-2026\0"]]],
    ]), $invoice, false],
    'wrong lexical issue date' => [array_replace_recursive($valid, [
        'aeat_original' => ['record' => ['IDFactura' => ['FechaExpedicionFactura' => '2026-10-24']]],
    ]), $invoice, false],
    'missing VERIFACTU usage flag' => [array_replace_recursive($valid, [
        'aeat_original' => ['record' => ['SistemaInformatico' => ['TipoUsoPosibleSoloVerifactu' => 'N']]],
    ]), $invoice, false],
    'multi OT mode forbidden' => [array_replace_recursive($valid, [
        'aeat_original' => ['record' => ['SistemaInformatico' => ['TipoUsoPosibleMultiOT' => 'S']]],
    ]), $invoice, false],
    'multiple OT forbidden' => [array_replace_recursive($valid, [
        'aeat_original' => ['record' => ['SistemaInformatico' => ['IndicadorMultiplesOT' => 'S']]],
    ]), $invoice, false],
];
$withoutId = $valid;
unset($withoutId['aeat_original']['record']['IDFactura']);
$cases['missing AEAT invoice identity'] = [$withoutId, $invoice, false];

$guard = new FiscalRecordUc074AeatOriginGuard();
$passed = 0;
$failed = 0;
foreach ($cases as $name => [$record, $source, $expectSuccess]) {
    $accepted = false;
    try {
        $guard->assertOfficial($record, $source);
        $accepted = true;
    } catch (SifException $error) {
        if ($error->getCode() !== 409) {
            throw $error;
        }
    }
    if ($accepted === $expectSuccess) {
        echo "[PASS] {$name}\n";
        ++$passed;
    } else {
        echo "[FAIL] {$name}\n";
        ++$failed;
    }
}
echo "UC-074 bound AEAT ALTA: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
