<?php

declare(strict_types=1);

/** UC-074 no-effect policy/scope checks. No DB, HTTP or fiscal side effects. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalNoEffectApprovalPolicy;
use Prisma\Sif\Service\InternalFiscalNoEffectScopeResolver;

$pass = 0;
$fail = 0;
function uc074test(string $name, callable $callback): void
{
    global $pass, $fail;
    try {
        $callback();
        ++$pass;
        echo "[PASS] $name\n";
    } catch (\Throwable $e) {
        ++$fail;
        echo "[FAIL] $name: {$e->getMessage()}\n";
    }
}
function uc074reject(callable $fn, int $code): void
{
    try {
        $fn();
    } catch (SifException $e) {
        if ($e->getCode() === $code) {
            return;
        }
        throw new \RuntimeException('Expected ' . $code . ', got ' . $e->getCode());
    }
    throw new \RuntimeException('Missing rejection HTTP ' . $code);
}
$policy = new FiscalNoEffectApprovalPolicy(
    'UC074-POLICY-V1',
    ['NO_PRICE_OR_SERVICE_CHANGE'],
    ['CONTACT_CHANGE']
);
$proposal = [
    'reason_code' => 'NO_PRICE_OR_SERVICE_CHANGE',
    'source_operation_type' => 'CONTACT_CHANGE',
    'source_operation_id' => 'INSCRIPTION:123',
    'approval_evidence' => [
        'legal_basis' => 'No fiscal field has been changed',
        'business_facts' => 'Only the contact telephone has changed',
        'no_fiscal_change_confirmed' => true,
    ],
];
uc074test('approved bounded evidence has no R fields', static function () use ($policy, $proposal): void {
    $r = $policy->classify($proposal);
    if ($r['classification']['decision'] !== 'NO_FISCAL_EFFECT'
        || isset($r['classification']['invoice_type'])
        || isset($r['classification']['rectification_mode'])
        || $r['classification']['source_uc'] !== 'UC-74'
    ) {
        throw new \RuntimeException('Incorrect no-effect classification');
    }
});
uc074test('missing policy configuration fails closed', static function () use ($proposal): void {
    uc074reject(static fn () => (new FiscalNoEffectApprovalPolicy('', [], []))->classify($proposal), 503);
});
uc074test('unlisted reason is denied', static function () use ($policy, $proposal): void {
    $bad = $proposal; $bad['reason_code'] = 'CANCEL_SERVICE';
    uc074reject(static fn () => $policy->classify($bad), 403);
});
uc074test('unlisted source operation is denied', static function () use ($policy, $proposal): void {
    $bad = $proposal; $bad['source_operation_type'] = 'ENROLLMENT_CANCELLATION';
    uc074reject(static fn () => $policy->classify($bad), 403);
});
uc074test('human confirmation must be true boolean', static function () use ($policy, $proposal): void {
    $bad = $proposal; $bad['approval_evidence']['no_fiscal_change_confirmed'] = 'true';
    uc074reject(static fn () => $policy->classify($bad), 422);
});
uc074test('narrative must be substantive', static function () use ($policy, $proposal): void {
    $bad = $proposal; $bad['approval_evidence']['legal_basis'] = 'x';
    uc074reject(static fn () => $policy->classify($bad), 422);
});
uc074test('unknown fiscal fields not accepted', static function () use ($policy, $proposal): void {
    $bad = $proposal; $bad['invoice_type'] = 'R1';
    uc074reject(static fn () => $policy->classify($bad), 422);
});
uc074test('unknown evidence fields not accepted', static function () use ($policy, $proposal): void {
    $bad = $proposal; $bad['approval_evidence']['refund_amount'] = '10.00';
    uc074reject(static fn () => $policy->classify($bad), 422);
});
uc074test('invalid business-operation reference not accepted', static function () use ($policy, $proposal): void {
    $bad = $proposal; $bad['source_operation_id'] = '../unsafe';
    uc074reject(static fn () => $policy->classify($bad), 422);
});
uc074test('role configuration must be explicit', static function (): void {
    try {
        new InternalFiscalNoEffectScopeResolver([]);
    } catch (\RuntimeException) {
        return;
    }
    throw new \RuntimeException('No-effect role config bypass');
});
uc074test('secretaria, gestio, facturacio can be explicitly granted', static function (): void {
    foreach (['SECRETARIA','GESTIO','FACTURACIO'] as $role) {
        $actor = (new InternalFiscalNoEffectScopeResolver([$role]))->resolve([
            'actor_id' => 'staff-test',
            'request_id' => 'signed-uc074',
            'roles' => [strtolower($role)],
        ]);
        if (($actor['fiscal_correction_scope']['approve_no_fiscal_effect'] ?? null) !== true
            || isset($actor['fiscal_correction_scope']['approve_rectification'])
        ) {
            throw new \RuntimeException('No-effect scope confusion');
        }
    }
});
uc074test('role spoofing is denied', static function (): void {
    $roles = new InternalFiscalNoEffectScopeResolver(['FACTURACIO']);
    uc074reject(static fn () => $roles->resolve([
        'actor_id' => 'outsider',
        'request_id' => 'signed',
        'roles' => ['CONSULTA'],
        'fiscal_correction_role' => 'FACTURACIO',
        'fiscal_correction_scope' => ['approve_no_fiscal_effect' => true],
    ]), 403);
});
uc074test('no implicit UC005 role grants no-effect', static function (): void {
    uc074reject(static fn () => (new InternalFiscalNoEffectScopeResolver(['SECRETARIA']))
        ->resolve(['actor_id' => 'x', 'request_id' => 'signed', 'roles' => ['RECTIFICATION']]), 403);
});
echo "UC074 NO_FISCAL_EFFECT policy and scopes: {$pass} PASS / {$fail} FAIL\n";
exit($pass > 0 && $fail === 0 ? 0 : 1);
