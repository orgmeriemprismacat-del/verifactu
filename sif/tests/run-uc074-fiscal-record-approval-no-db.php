<?php

declare(strict_types=1);

/** UC-074 fiscal-record classification fingerprint and role smoke tests. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordUc074Fingerprint;
use Prisma\Sif\Service\InternalFiscalRecordApprovalScopeResolver;

$pass = 0;
$fail = 0;
function uc074recordTest(string $name, callable $fn): void
{
    global $pass, $fail;
    try {
        $fn();
        echo "[PASS] $name\n";
        ++$pass;
    } catch (\Throwable $e) {
        echo "[FAIL] $name: {$e->getMessage()}\n";
        ++$fail;
    }
}
function uc074recordReject(callable $fn, int $expected): void
{
    try {
        $fn();
    } catch (SifException $e) {
        if ($e->getCode() === $expected) {
            return;
        }
        throw new \RuntimeException('Expected ' . $expected . ', got ' . $e->getCode());
    }
    throw new \RuntimeException('Missing rejection ' . $expected);
}
$fingerprints = new FiscalRecordUc074Fingerprint();
$input = [
    'reason' => 'FACTURA_EMESA_PER_ERROR',
    'cancellation_mode' => 'NORMAL',
    'reference' => 'UC074-APPROVAL-EXAMPLE',
];
uc074recordTest('equivalent command has stable fingerprint', static function () use ($fingerprints, $input): void {
    $a = $fingerprints->calculate('ANULACIO', $input);
    $b = $fingerprints->calculate('ANULACIO', array_reverse($input, true));
    if (!hash_equals($a, $b) || preg_match('/^[a-f0-9]{64}$/D', $a) !== 1) {
        throw new \RuntimeException('Fingerprint not stable');
    }
});
uc074recordTest('server-owned actor fields do not alter approval', static function () use ($fingerprints, $input): void {
    $withActor = $input + ['created_by' => 'operator', 'actor_role' => 'FACTURACIO'];
    if (!hash_equals($fingerprints->calculate('ANULACIO', $input), $fingerprints->calculate('ANULACIO', $withActor))) {
        throw new \RuntimeException('Actor fields affected approval');
    }
});
uc074recordTest('adding classification event does not alter frozen business request', static function () use ($fingerprints, $input): void {
    $bound = $input + ['classification_event_uuid' => '7bbdfe22-4e6d-4aa2-97fb-115451c7a001'];
    if (!hash_equals($fingerprints->calculate('ANULACIO', $input), $fingerprints->calculate('ANULACIO', $bound))) {
        throw new \RuntimeException('Approval UUID changed frozen request');
    }
});
uc074recordTest('type change alters fingerprint', static function () use ($fingerprints, $input): void {
    if (hash_equals($fingerprints->calculate('ANULACIO', $input), $fingerprints->calculate('SUBSANACIO', $input))) {
        throw new \RuntimeException('Record types conflated');
    }
});
uc074recordTest('reason change alters fingerprint', static function () use ($fingerprints, $input): void {
    $changed = $input; $changed['reason'] = 'ALTRE_MOTIU';
    if (hash_equals($fingerprints->calculate('ANULACIO', $input), $fingerprints->calculate('ANULACIO', $changed))) {
        throw new \RuntimeException('Reason mismatch was ignored');
    }
});
uc074recordTest('mode change alters fingerprint', static function () use ($fingerprints, $input): void {
    $changed = $input; $changed['cancellation_mode'] = 'RECHAZO_PREVIO';
    if (hash_equals($fingerprints->calculate('ANULACIO', $input), $fingerprints->calculate('ANULACIO', $changed))) {
        throw new \RuntimeException('Mode mismatch was ignored');
    }
});
uc074recordTest('unknown record type rejected', static function () use ($fingerprints, $input): void {
    uc074recordReject(static fn () => $fingerprints->calculate('RECTIFICATION', $input), 422);
});
uc074recordTest('missing role configuration is blocked', static function (): void {
    try {
        new InternalFiscalRecordApprovalScopeResolver([]);
    } catch (\RuntimeException) {
        return;
    }
    throw new \RuntimeException('Unconfigured role accepted');
});
uc074recordTest('explicitly configured secretaria, gestio and facturacio are eligible', static function (): void {
    foreach (['SECRETARIA', 'GESTIO', 'FACTURACIO'] as $role) {
        $actor = (new InternalFiscalRecordApprovalScopeResolver([$role]))->resolve([
            'actor_id' => 'operator-test',
            'request_id' => 'signed-actor-test',
            'roles' => [strtolower($role)],
        ]);
        if (($actor['fiscal_correction_scope']['approve_record_correction'] ?? false) !== true
            || isset($actor['fiscal_correction_scope']['approve_rectification'])
        ) {
            throw new \RuntimeException('Record role not segregated');
        }
    }
});
uc074recordTest('cannot forge server-owned fiscal role', static function (): void {
    uc074recordReject(static fn () => (new InternalFiscalRecordApprovalScopeResolver(['FACTURACIO']))->resolve([
        'actor_id' => 'outsider',
        'request_id' => 'signed-actor-test',
        'roles' => ['CONSULTA'],
        'fiscal_correction_role' => 'FACTURACIO',
        'fiscal_correction_scope' => ['approve_record_correction' => true],
    ]), 403);
});
uc074recordTest('UC005-only permissions do not grant record approval', static function (): void {
    uc074recordReject(static fn () => (new InternalFiscalRecordApprovalScopeResolver(['SECRETARIA']))->resolve([
        'actor_id' => 'other-operator',
        'request_id' => 'signed-actor-test',
        'roles' => ['UC005_RECTIFICATION'],
    ]), 403);
});

echo "UC-074 fiscal record approval gates: $pass PASS / $fail FAIL\n";
exit($pass === 11 && $fail === 0 ? 0 : 1);
