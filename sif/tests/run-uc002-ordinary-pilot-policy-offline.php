<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Service/Uc002OrdinaryPilotPolicy.php';

use Prisma\Sif\Service\Uc002OrdinaryPilotPolicy;

$originalFlag = getenv('SIF_UC002_ORDINARY_CORE_ENABLED');
$key = 'INTRANET|PAGAMENT|COMMAND:12345678-1234-4234-8234-123456789abc';
$base = [
    'source_channel' => 'INTRANET',
    'method' => 'TRANSFERENCIA',
    'movement_type' => 'CHARGE',
    'idempotency_key' => $key,
];
$cases = [
    ['flag missing', null, 'test', [], false],
    ['flag zero', '0', 'test', [], false],
    ['development', '1', 'development', [], true],
    ['test', '1', 'test', [], true],
    ['preproduction', '1', 'preproduction', [], true],
    ['production forbidden', '1', 'production', [], false],
    ['unknown env forbidden', '1', 'dev', [], false],
    ['manual method', '1', 'test', ['method' => 'MANUAL'], true],
    ['Redsys method', '1', 'test', ['method' => 'REDSYS'], false],
    ['WEB channel', '1', 'test', ['source_channel' => 'WEB'], false],
    ['other movement', '1', 'test', ['movement_type' => 'COMPENSATION'], false],
    ['missing key', '1', 'test', ['idempotency_key' => null], false],
    ['other namespace', '1', 'test', ['idempotency_key' => 'OTHER|' . $key], false],
    ['malformed key', '1', 'test', ['idempotency_key' => 'INTRANET|PAGAMENT|COMMAND:xyz'], false],
    ['UUID v1 forbidden', '1', 'test', ['idempotency_key' => 'INTRANET|PAGAMENT|COMMAND:12345678-1234-1234-8234-123456789abc'], false],
    ['uppercase UUID forbidden', '1', 'test', ['idempotency_key' => 'INTRANET|PAGAMENT|COMMAND:12345678-1234-4234-8234-123456789ABC'], false],
    ['trailing suffix forbidden', '1', 'test', ['idempotency_key' => $key . '|OTHER'], false],
];
$passed = 0;
try {
    foreach ($cases as [$label, $flag, $env, $overrides, $expected]) {
        if ($flag === null) {
            putenv('SIF_UC002_ORDINARY_CORE_ENABLED');
        } else {
            putenv('SIF_UC002_ORDINARY_CORE_ENABLED=' . $flag);
        }
        $actual = Uc002OrdinaryPilotPolicy::enabled(['env' => $env], array_replace($base, $overrides));
        if ($actual !== $expected) {
            throw new RuntimeException($label . ': expected ' . ($expected ? 'true' : 'false'));
        }
        ++$passed;
    }
} finally {
    if ($originalFlag === false) {
        putenv('SIF_UC002_ORDINARY_CORE_ENABLED');
    } else {
        putenv('SIF_UC002_ORDINARY_CORE_ENABLED=' . $originalFlag);
    }
}
echo "UC002 ordinary pilot policy: {$passed}/" . count($cases) . " PASS (pure PHP; no DB/HTTP)\n";
