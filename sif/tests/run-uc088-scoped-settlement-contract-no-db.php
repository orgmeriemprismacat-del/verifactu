<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RecipientScopedCheckoutPayerResolver;
use Prisma\Sif\Service\RecipientScopedReceiptContract as Contract;
use Prisma\Sif\Service\RecipientScopedReceiptRoutePlanner as Planner;

$operation = '11111111-1111-4111-8111-111111111111';
$intentUuid = '22222222-2222-4222-8222-222222222222';
$lineUuid = '33333333-3333-4333-8333-333333333333';
$otherLine = '44444444-4444-4444-8444-444444444444';
$invoiceUuid = '55555555-5555-4555-8555-555555555555';
$billing = [
    'name' => 'Fiscal Recipient A', 'nif' => '12345678Z', 'id_type' => 'NIF',
    'address' => 'Carrer de prova 1', 'cp' => '08001', 'city' => 'Barcelona',
    'province' => 'Barcelona', 'country' => 'ES', 'email' => 'fiscal-a@example.invalid',
];
$snapshot = [
    'recipient_scoped_protocol' => 'UC088_V1', 'operation' => ['uuid' => $operation],
    'payment' => ['idpag' => 71, 'amount' => '0.50'], 'pack' => ['ID_PACK' => 16],
    'confirmed_billing' => $billing,
    'declared_payer' => ['source' => 'PAY_CHECKOUT_DECLARED', 'name' => 'Payer B', 'document' => '87654321X'],
    'billing_confirmed_at' => '2026-10-27T10:00:00Z',
    'recipient_payment_scope' => [
        'idpag' => 71, 'recipient_key' => 'NIF:12345678Z', 'receipt_amount' => '0.50', 'inscription_ids' => [702],
    ],
    'scoped_receipt' => [
        'version' => 1, 'request_key' => 'UC088|SCOPE|702', 'recipient_key' => 'NIF:12345678Z',
        'selected_inscription_ids' => [702], 'scope_sha256' => str_repeat('a', 64),
        'expires_at' => '2026-10-27 11:00:00', 'requested_expires_at' => null,
        'allocations' => [['id_insc' => 702, 'uuid_line' => $lineUuid, 'amount' => '0.50']],
    ],
    'items' => [['inscription' => ['ID' => 701]], ['inscription' => ['ID' => 702]]],
];
$intent = [
    'UUID_INTENT' => $intentUuid, 'SOURCE_TYPE' => 'PACK', 'SOURCE_ID' => '16', 'TERMINAL' => '01', 'IDPAG' => 71,
    'DS_ORDER' => '123456789012', 'CURRENCY' => 'EUR', 'EXPECTED_AMOUNT' => '0.50', 'EXPIRES_AT' => '2026-10-27 11:00:00',
    'SNAPSHOT_JSON' => json_encode($snapshot, JSON_THROW_ON_ERROR),
];
$line = [
    'uuid_line' => $lineUuid, 'ordinal' => 1, 'id_insc' => 702, 'recipient_key' => 'NIF:12345678Z',
    'description' => 'Frozen educational service', 'gross_amount' => '0.80', 'discount_amount' => '0.00',
    'net_amount' => '0.80', 'pending_amount' => '0.80', 'covered_before' => '0.00', 'paid_before' => '0.00',
    'discount_materialized_before' => '0.00', 'tax_regime' => 'EXEMPT', 'exemption_reason' => 'E1',
    'discount_origin' => '', 'discount_text' => '',
];
$scope = ['selected_lines' => [$line], 'invoice_coverage' => []];
$count = 0;
$check = static function (bool $condition, string $label) use (&$count): void {
    if (!$condition) throw new RuntimeException($label);
    ++$count;
    echo "PASS {$label}\n";
};
$reject = static function (callable $action, string $label) use ($check): void {
    try { $action(); } catch (SifException $e) {
        $check(in_array($e->getCode(), [409, 422], true), $label);
        return;
    }
    throw new RuntimeException('Unexpected acceptance: ' . $label);
};
$receipt = Contract::fromIntent($intent);
$check($receipt['selected_inscription_ids'] === [702], 'one receipt freezes exactly its selected enrollment');
$check($receipt['recipient_key'] === 'NIF:12345678Z', 'recipient comes from confirmed fiscal identity');
$check($receipt['payer']['ref'] !== 'DOC-SHA256:' . hash('sha256', '12345678Z'), 'declared payer is independent of invoice recipient');
$check(Contract::isScoped(['recipient_scoped_protocol' => null]), 'an explicit invalid protocol cannot fall back to the old worker');
$reordered = $intent;
$reordered['SNAPSHOT_JSON'] = json_encode(array_reverse($snapshot, true), JSON_THROW_ON_ERROR);
$check(Contract::fromIntent($reordered)['snapshot_sha256'] === $receipt['snapshot_sha256'], 'frozen intent hash survives JSON object key ordering');
$group = $intent; $group['SOURCE_TYPE'] = 'GRUP'; $group['SOURCE_ID'] = '71';
$groupSnapshot = $snapshot; $groupSnapshot['items'] = [$snapshot['items'][1]];
$group['SNAPSHOT_JSON'] = json_encode($groupSnapshot, JSON_THROW_ON_ERROR);
$check(Contract::fromIntent($group)['source_type'] === 'GRUP', 'a one-participant group keeps its supported contract');

foreach ([
    'protocol null' => static function (array &$s): void { $s['recipient_scoped_protocol'] = null; },
    'different recipient' => static function (array &$s): void { $s['scoped_receipt']['recipient_key'] = 'NIF:87654321X'; },
    'scope selection changed' => static function (array &$s): void { $s['recipient_payment_scope']['inscription_ids'] = [701]; },
    'selected outside family' => static function (array &$s): void { $s['items'][1]['inscription']['ID'] = 703; },
    'duplicate family' => static function (array &$s): void { $s['items'][1] = $s['items'][0]; },
    'wrong allocation amount' => static function (array &$s): void { $s['scoped_receipt']['allocations'][0]['amount'] = '0.49'; },
    'foreign allocation enrollment' => static function (array &$s): void { $s['scoped_receipt']['allocations'][0]['id_insc'] = 701; },
    'malformed allocation line' => static function (array &$s): void { $s['scoped_receipt']['allocations'][0]['uuid_line'] = 'unknown'; },
    'missing scope hash' => static function (array &$s): void { unset($s['scoped_receipt']['scope_sha256']); },
    'missing request identity' => static function (array &$s): void { $s['scoped_receipt']['request_key'] = ''; },
    'missing confirmation time' => static function (array &$s): void { unset($s['billing_confirmed_at']); },
    'ambiguous declared payer' => static function (array &$s): void { $s['declared_payer']['document'] = 'unknown'; },
    'missing fiscal postal data' => static function (array &$s): void { unset($s['confirmed_billing']['address']); },
    'changed operation' => static function (array &$s): void { $s['operation']['uuid'] = 'legacy-idpag'; },
] as $label => $mutate) {
    $badSnapshot = $snapshot; $mutate($badSnapshot);
    $bad = $intent; $bad['SNAPSHOT_JSON'] = json_encode($badSnapshot, JSON_THROW_ON_ERROR);
    $reject(static fn() => Contract::fromIntent($bad), $label);
}
foreach (['DS_ORDER' => 'bad order', 'CURRENCY' => 'USD', 'UUID_INTENT' => 'unknown', 'EXPECTED_AMOUNT' => '0.51', 'SOURCE_ID' => '17', 'TERMINAL' => 'x', 'EXPIRES_AT' => '2026-10-27 12:00:00'] as $key => $value) {
    $bad = $intent; $bad[$key] = $value;
    $reject(static fn() => Contract::fromIntent($bad), 'invalid bank intent field ' . $key);
}
$planner = new Planner();
$prepared = $planner->preflight($receipt, $scope);
$check($prepared['route']['invoice_allocations'] === [] && $prepared['route']['new_invoice_amount'] === '0.50', 'first scoped receipt invoices only real uncovered money');
$check($prepared['invoice_payload']['totals']['total'] === '0.50', 'new fiscal payload matches the exact receipt');
$check(array_column($prepared['invoice_payload']['relations'], 'source_id') === [16, 702], 'new document relations do not claim unselected enrollments');
$partialScope = $scope;
$partialScope['selected_lines'][0] = array_replace($line, ['covered_before' => '0.40', 'paid_before' => '0.10', 'pending_amount' => '0.70']);
$partialScope['invoice_coverage'] = [[
    'uuid_factura' => $invoiceUuid, 'issue_order' => 1, 'recipient_key' => 'NIF:12345678Z',
    'covered_amount' => '0.70', 'allocated_before' => '0.10',
    'links' => [
        ['uuid_line' => $otherLine, 'id_insc' => 701, 'invoice_line_id' => 10, 'linked_amount' => '0.30', 'paid_before' => '0.00'],
        ['uuid_line' => $lineUuid, 'id_insc' => 702, 'invoice_line_id' => 11, 'linked_amount' => '0.40', 'paid_before' => '0.10'],
    ],
]];
$mixed = $planner->preflight($receipt, $partialScope);
$check($mixed['route']['invoice_allocations'] === [['uuid_factura' => $invoiceUuid, 'amount' => '0.30']], 'older coverage pays only the selected share of a multiline invoice');
$check($mixed['route']['new_invoice_amount'] === '0.20', 'mixed receipt emits only the twenty uncovered cents');
$check(array_column($mixed['route']['existing_attributions'], 'id_insc') === [702], 'another selected-out enrollment never consumes the receipt');
$check($mixed['invoice_payload']['shared_net_line_links'][0]['net_amount'] === '0.20', 'new exact net link remains quantitative');
$bad = $partialScope; $bad['invoice_coverage'][0]['recipient_key'] = 'NIF:87654321X';
$reject(static fn() => $planner->preflight($receipt, $bad), 'existing invoice from another recipient is rejected');
$bad = $scope; $bad['selected_lines'][0]['pending_amount'] = '0.49';
$reject(static fn() => $planner->preflight($receipt, $bad), 'receipt cannot exceed selected commercial pending cents');
$bad = $scope; $bad['selected_lines'][0]['covered_before'] = '0.40';
$reject(static fn() => $planner->preflight($receipt, $bad), 'unattributed prior coverage cannot be silently invoiced twice');
$bad = $scope; $bad['selected_lines'][0]['recipient_key'] = 'NIF:87654321X';
$reject(static fn() => $planner->preflight($receipt, $bad), 'selected receiver cannot change after bank confirmation');
$bad = $scope; $bad['selected_lines'][0]['id_insc'] = 701;
$reject(static fn() => $planner->preflight($receipt, $bad), 'selected enrollment cannot change after bank confirmation');
$discount = $scope;
$discount['selected_lines'][0]['gross_amount'] = '1.00';
$discount['selected_lines'][0]['discount_amount'] = '0.20';
$reject(static fn() => $planner->preflight($receipt, $discount), 'missing discount provenance blocks before the bank opens');
$discount['selected_lines'][0]['discount_origin'] = 'PACK';
$discount['selected_lines'][0]['discount_text'] = 'Descompte pack';
$discounted = $planner->preflight($receipt, $discount);
$check($discounted['invoice_payload']['totals']['discount'] === '0.12', 'discount cumulative cents use the established fiscal builder');
$check(count($discounted['invoice_payload']['lines']) === 2, 'gross and discount remain separate fiscal lines');
$resolver = new RecipientScopedCheckoutPayerResolver();
$owners = $resolver->resolve($receipt);
$check(array_keys($owners['owners']) === [702], 'ownership provenance covers only this receipt selection');
$check($owners['owners'][702]['ref'] === $receipt['payer']['ref'], 'money owner follows declared payer, not invoice identity');
$check($owners === $resolver->resolve(Contract::fromIntent($reordered)), 'owner evidence is stable under frozen JSON object ordering');

echo "UC088 scoped settlement contract: {$count} PASS (native PHP, no database/bank).\n";
