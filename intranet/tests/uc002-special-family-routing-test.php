<?php

declare(strict_types=1);

/**
 * UC-002 pure regression: generic payment must not bypass special payer flows.
 * No request, session, PDO, bank operation or fiscal mutation is performed.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require_once dirname(__DIR__) . '/SifPaymentWorkspace.php';

function uc002SpecialContext(string $variant, bool $readIntegrity = true): array
{
    return [
        'invoice' => ['uuid_factura' => '11111111-1111-4111-8111-111111111111'],
        'financial' => ['total' => '100.00', 'paid' => '0.00', 'outstanding' => '100.00'],
        'flow_variant' => $variant,
        'read_integrity' => $readIntegrity,
        'payments' => [],
        'relations' => [],
        'resolved_relations' => [],
        'lines' => [],
    ];
}
function uc002SpecialDecide(string $variant, array $extra = [], bool $trusted = true): array
{
    return SifPaymentWorkspace::decide(
        uc002SpecialContext($variant, $trusted),
        array_replace(['operation' => 'PAY', 'method' => 'MANUAL', 'amount' => '25.00'], $extra)
    );
}
function uc002SpecialAssertRoute(array $decision, string $action, string $route): void
{
    if (($decision['action'] ?? null) !== $action
        || ($decision['route'] ?? null) !== $route
        || ($decision['mutation_allowed'] ?? null) !== false) {
        throw new RuntimeException('Unexpected UC002 route: ' . json_encode($decision));
    }
}
function uc002SpecialAssertThrows(callable $fn): void
{
    try {
        $fn();
    } catch (LogicException) {
        return;
    }
    throw new RuntimeException('Generic payment builder incorrectly accepted special fiscal origin');
}

$cases = [
    'PACK cannot use generic charge' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('PACK'), 'ROUTE_SPECIAL_PAYMENT', 'UC-15'),
    'GRUP cannot use generic charge' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('GRUP'), 'ROUTE_SPECIAL_PAYMENT', 'UC-20'),
    'REGAL cannot use generic charge' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('REGAL'), 'ROUTE_SPECIAL_PAYMENT', 'UC-17'),
    'USOC cannot use generic charge' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('USOC'), 'ROUTE_SPECIAL_PAYMENT', 'UC-13/UC-111'),
    'company responsible cannot use generic charge' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('EMPRESA_RESPONSABLE'), 'ROUTE_SPECIAL_PAYMENT', 'UC-22/UC-50'),
    'unknown fiscal variant fails closed' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('UNKNOWN'), 'REVIEW_FISCAL_SOURCE', 'UC-002/UC-022'),
    'explicit claim beats PACK route' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('PACK', ['is_claim' => true]), 'ROUTE_CLAIM_PAYMENT', 'UC-24'),
    'claim origin beats generic excess calculation' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('RECLAMACIO', ['amount' => '150.00']), 'ROUTE_CLAIM_PAYMENT', 'UC-24'),
    'PACK installment stays on its special route' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('PACK', ['is_installment' => true]), 'ROUTE_SPECIAL_PAYMENT', 'UC-15'),
    'PACK credit stays on its special route' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('PACK', ['method' => 'COMPENSACIO']), 'ROUTE_SPECIAL_PAYMENT', 'UC-15'),
    'incomplete SIF read wins over special family' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('PACK', [], false), 'REVIEW_SIF_SNAPSHOT', 'UC-002/UC-025'),
    'REDSYS requires reconciliation before special dispatch' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('PACK', ['method' => 'REDSYS']), 'RECONCILIATION_REQUIRED', 'UC-25'),
    'existing payment reallocation preserves UC105 route' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('PACK', ['operation' => 'SPLIT']), 'ROUTE_UC105', 'UC-105'),
    'ordinary course still uses governed registerPayment' => static function (): void {
        $d = uc002SpecialDecide('CURS');
        if (($d['action'] ?? null) !== 'REGISTER_PAYMENT'
            || ($d['mutation_allowed'] ?? null) !== true) {
            throw new RuntimeException('Ordinary course path regressed');
        }
    },
    'ordinary course excess still routes UC104' => static fn() =>
        uc002SpecialAssertRoute(uc002SpecialDecide('CURS', ['amount' => '150.00']), 'ROUTE_UC104', 'UC-104'),
    'generic payment payload rejects PACK' => static fn() =>
        uc002SpecialAssertThrows(static fn() => SifPaymentWorkspace::buildPaymentPayload(
            uc002SpecialContext('PACK'),
            ['amount' => '25.00', 'method' => 'MANUAL', 'command_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
            'operator'
        )),
];

$passed = $failed = 0;
foreach ($cases as $name => $fn) {
    try {
        $fn();
        ++$passed;
        echo '[PASS] ', $name, PHP_EOL;
    } catch (Throwable $e) {
        ++$failed;
        echo '[FAIL] ', $name, ': ', $e->getMessage(), PHP_EOL;
    }
}
echo "UC002 special family routes: {$passed} PASS / {$failed} FAIL", PHP_EOL;
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
