<?php

declare(strict_types=1);

/**
 * UC004: issuer identity must come from SIF_ISSUER_NAME before ALTA freeze.
 * Read-only offline test; no database, AEAT transport, invoices or PDF writes.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Exception\SifException;

$keys = [
    'SIF_ENV',
    'SIF_ISSUER_NAME',
    'SIF_ISSUER_NIF',
    'SIF_ISSUER_ADDRESS',
    'SIF_ISSUER_POSTAL_CODE',
    'SIF_ISSUER_CITY',
    'SIF_ISSUER_PROVINCE',
    'SIF_ISSUER_COUNTRY',
    'SIF_AEAT_SYSTEM_NAME',
    'SIF_AEAT_SYSTEM_ID',
    'SIF_AEAT_SYSTEM_VERSION',
    'SIF_AEAT_INSTALLATION_ID',
    'SIF_AEAT_SYSTEM_PRODUCER_NAME',
    'SIF_AEAT_SYSTEM_PRODUCER_NIF',
];
$old = [];
foreach ($keys as $key) {
    $old[$key] = getenv($key);
}
$set = static function (string $key, ?string $value): void {
    putenv($value === null ? $key : ($key . '=' . $value));
};
$passed = 0;
$failed = 0;
$check = static function (string $label, bool $ok) use (&$passed, &$failed): void {
    if ($ok) { ++$passed; } else { ++$failed; }
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};
$factory = new FiscalSnapshotFactory();
$method = new ReflectionMethod(FiscalSnapshotFactory::class, 'runtimeIdentity');
$identity = static fn (): array => $method->invoke($factory);
$rejects = static function () use ($identity): bool {
    try {
        $identity();
    } catch (SifException $e) {
        return str_contains($e->getMessage(), 'SIF_ISSUER_NAME');
    }
    return false;
};
$officialName = 'Associació per al Desenvolupament Infantil i Familiar PrisMa';

try {
    foreach ([
        'SIF_ISSUER_NIF' => 'G17881988',
        'SIF_ISSUER_ADDRESS' => 'Carrer Fiscal 12',
        'SIF_ISSUER_POSTAL_CODE' => '08001',
        'SIF_ISSUER_CITY' => 'Barcelona',
        'SIF_ISSUER_PROVINCE' => 'Barcelona',
        'SIF_ISSUER_COUNTRY' => 'ES',
        'SIF_AEAT_SYSTEM_NAME' => 'SIF PrisMa TEST',
        'SIF_AEAT_SYSTEM_ID' => 'PM',
        'SIF_AEAT_SYSTEM_VERSION' => 'offline-test',
        'SIF_AEAT_INSTALLATION_ID' => 'LOCAL-TEST',
    ] as $key => $value) {
        $set($key, $value);
    }
    $set('SIF_AEAT_SYSTEM_PRODUCER_NAME', null);
    $set('SIF_AEAT_SYSTEM_PRODUCER_NIF', null);

    $set('SIF_ISSUER_NAME', null);
    foreach (['DEVELOPMENT', 'DEV', 'PRE', 'PREPRODUCTION', 'PRODUCTION', 'PROD', 'STAGING'] as $environment) {
        $set('SIF_ENV', $environment);
        $check($environment . ' rejects missing issuer before immutable freeze', $rejects());
    }

    $set('SIF_ENV', 'development');
    $set('SIF_ISSUER_NAME', '    ');
    $check('DEV rejects whitespace-only fiscal issuer', $rejects());
    $set('SIF_ISSUER_NAME', '0');
    $check('DEV rejects a zero-like fiscal issuer', $rejects());

    $set('SIF_ISSUER_NAME', '  ' . $officialName . '  ');
    $frozen = $identity();
    $check('DEV freezes exact configured legal name, not shortened label',
        $frozen['issuer']['name'] === $officialName
        && $frozen['issuer']['nif'] === 'G17881988'
        && $frozen['system']['producer_name'] === $officialName);

    $set('SIF_ENV', 'PRE');
    $set('SIF_ISSUER_NAME', $officialName);
    $frozen = $identity();
    $check('PRE freezes the configured name, never a test fallback',
        $frozen['issuer']['name'] === $officialName);

    foreach (['LOCAL', 'TEST'] as $environment) {
        $set('SIF_ENV', $environment);
        $set('SIF_ISSUER_NAME', null);
        $frozen = $identity();
        $check($environment . ' fixture fallback is full legal name',
            $frozen['issuer']['name'] === $officialName);
    }

    $config = (string) file_get_contents(dirname(__DIR__) . '/config/sif.php');
    $check('Configuration fallback is fixture-only, never DEV/PRE/PROD',
        str_contains($config, "'name' => getenv('SIF_ISSUER_NAME') ?: (\$allowLocalFixtureFallback")
        && str_contains($config, "? 'Associació per al Desenvolupament Infantil i Familiar PrisMa' : '')"));

    $preflight = (string) file_get_contents(dirname(__DIR__) . '/scripts/preflight-invoice-issue.php');
    $check('Invoice issue preflight validates real runtime value and parity',
        str_contains($preflight, 'issuer_name_matches_runtime')
        && str_contains($preflight, 'hash_equals($runtimeIssuerName, $issuerName)'));
} finally {
    foreach ($old as $key => $value) {
        $set($key, $value === false ? null : $value);
    }
}

echo "UC004 issuer runtime identity: {$passed} PASS, {$failed} FAIL (no DB)\n";
exit($failed === 0 ? 0 : 1);
