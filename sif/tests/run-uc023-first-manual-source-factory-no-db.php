<?php

declare(strict_types=1);

// Native source-factory test. No MySQL, bank connection, signing service or
// fiscal side effects: only the enabled-source construction contract.
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionTrustedReceiptGate;

$keys = [
    'SIF_ENV',
    'SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED',
    'SIF_UC023_MANUAL_ATTESTATION_KEY_ID',
    'SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX',
];
$previous = [];
foreach ($keys as $key) $previous[$key] = getenv($key);
$passed = $failed = 0;
function factoryCase(string $title, callable $run): void
{
    global $passed, $failed;
    try { $run(); echo "PASS $title\n"; ++$passed; }
    catch (\Throwable $e) { echo "FAIL $title: {$e->getMessage()}\n"; ++$failed; }
}
function factoryReject(callable $run, int $code): void
{
    try { $run(); }
    catch (SifException $e) { if ($e->getCode() === $code) return; throw $e; }
    throw new \RuntimeException('Unsafe independent source accepted');
}

const UC023_FACTORY_OPERATION = '11111111-1111-4111-8111-111111111111';
try {
    putenv('SIF_ENV=test');
    putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED');
    putenv('SIF_UC023_MANUAL_ATTESTATION_KEY_ID=uc023-test-key');
    putenv('SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX=' . str_repeat('a', 64));
    factoryCase('injected test closure cannot authorize a fiscal writer', static function(): void {
        $gate = new ManualFirstFractionTrustedReceiptGate(static fn() => []);
        factoryReject(static fn() => $gate->assertConfiguredIndependentEvidenceSource(), 503);
    });
    factoryCase('disabled source cannot construct the approved gate', static fn() =>
        factoryReject(static fn() => ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource(
            UC023_FACTORY_OPERATION
        ), 503)
    );
    putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED=1');
    factoryCase('approved source factory constructs an environment-qualified gate', static function(): void {
        $gate = ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource(UC023_FACTORY_OPERATION);
        $gate->assertConfiguredIndependentEvidenceSource();
    });
    factoryCase('disabling source after construction immediately revokes the gate', static function(): void {
        $gate = ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource(UC023_FACTORY_OPERATION);
        putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED');
        try { factoryReject(static fn() => $gate->assertConfiguredIndependentEvidenceSource(), 503); }
        finally { putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED=1'); }
    });
    factoryCase('cross-environment use of gate is forbidden', static function(): void {
        $gate = ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource(UC023_FACTORY_OPERATION);
        putenv('SIF_ENV=preproduction');
        try { factoryReject(static fn() => $gate->assertConfiguredIndependentEvidenceSource(), 503); }
        finally { putenv('SIF_ENV=test'); }
    });
    factoryCase('malformed independent key cannot enable source', static function(): void {
        putenv('SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX=weak');
        try {
            try { ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource(UC023_FACTORY_OPERATION); }
            catch (\InvalidArgumentException) { return; }
            throw new \RuntimeException('Malformed bank attestation key accepted');
        } finally {
            putenv('SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX=' . str_repeat('a', 64));
        }
    });
    factoryCase('PRODUCTION cannot enable first manual independent source', static function(): void {
        putenv('SIF_ENV=production');
        try { factoryReject(static fn() => ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource(
            UC023_FACTORY_OPERATION
        ), 503); }
        finally { putenv('SIF_ENV=test'); }
    });
} finally {
    foreach ($previous as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
printf("UC023 first manual configured evidence factory: %d PASS / %d FAIL\n", $passed, $failed);
exit($passed === 7 && $failed === 0 ? 0 : 1);
