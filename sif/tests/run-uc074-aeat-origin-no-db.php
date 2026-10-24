<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordUc074AeatOriginGuard;

$valid = ['aeat_original' => [
    'type' => 'RegistroAlta',
    'header' => ['Cabecera' => 'x'],
    'record' => [
        'IDFactura' => ['NumSerieFactura' => 'A/1'],
        'SistemaInformatico' => ['NombreRazon' => 'Prisma'],
    ],
]];
$tests = [
    ['full AEAT original', $valid, true],
    ['no AEAT source', [], false],
    ['null AEAT source', ['aeat_original' => null], false],
    ['wrong AEAT type', array_replace_recursive($valid, ['aeat_original' => ['type' => 'RegistroAnulacion']]), false],
    ['missing header', ['aeat_original' => ['type' => 'RegistroAlta', 'record' => $valid['aeat_original']['record']]], false],
    ['empty header', ['aeat_original' => ['type' => 'RegistroAlta', 'header' => [], 'record' => $valid['aeat_original']['record']]], false],
    ['wrong record scalar', ['aeat_original' => ['type' => 'RegistroAlta', 'header' => ['a' => 1], 'record' => 'invalid']], false],
    ['missing IDFactura', ['aeat_original' => ['type' => 'RegistroAlta', 'header' => ['a' => 1], 'record' => ['SistemaInformatico' => ['b' => 1]]]], false],
    ['missing SistemaInformatico', ['aeat_original' => ['type' => 'RegistroAlta', 'header' => ['a' => 1], 'record' => ['IDFactura' => ['b' => 1]]]], false],
];

$guard = new FiscalRecordUc074AeatOriginGuard();
$pass = 0;
$fail = 0;
foreach ($tests as [$name, $payload, $expected]) {
    $accepted = false;
    try {
        $guard->assertOfficial($payload);
        $accepted = true;
    } catch (SifException $e) {
        if ($e->getCode() !== 409) {
            throw $e;
        }
    }
    if ($accepted === $expected) {
        echo "[PASS] {$name}\n";
        ++$pass;
    } else {
        echo "[FAIL] {$name}\n";
        ++$fail;
    }
}
echo "UC-074 AEAT original: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 && $pass === count($tests) ? 0 : 1);
