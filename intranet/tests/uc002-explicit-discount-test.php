<?php
declare(strict_types=1);
require dirname(__DIR__) . '/SifPaymentWorkspace.php';
$passed = 0;
$check = static function (string $label, bool $value) use (&$passed): void { if (!$value) throw new RuntimeException('FAIL ' . $label); ++$passed; echo "PASS $label\n"; };
$base = [
    'invoice' => ['uuid_factura' => '11111111-1111-4111-8111-111111111111', 'totals' => ['total' => '85.00']],
    'relations' => [['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'RELATION_TYPE' => 'ORIGIN']],
    'lines' => [
        ['ID' => 1, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'TOTAL' => '100.00'],
        ['ID' => 2, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'TOTAL' => '-10.00'],
        ['ID' => 3, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'TOTAL' => '-5.00'],
    ], 'payments' => [],
];
$form = ['amount' => '40.00', 'method' => 'MANUAL', 'reference' => 'R-1', 'is_claim' => false, 'is_installment' => false];
$decision = static fn ($v, $f) => SifPaymentWorkspace::decide(SifPaymentWorkspace::projectInvoiceView($v), $f);
$r = $decision($base, $form);
$check('explicit enrollment discounts allow net partial receipt', $r['action'] === 'REGISTER_PAYMENT' && $r['enrollment_allocations'][0]['amount'] === '40.00');
$r = $decision($base, array_replace($form, ['amount' => '85.00']));
$check('explicit discounts allow full net receipt', $r['action'] === 'REGISTER_PAYMENT');
$r = $decision($base, array_replace($form, ['amount' => '85.01']));
$check('gross amount cannot override net invoice balance', $r['action'] === 'ROUTE_UC104');
foreach (['unlinked', 'different enrollment', 'second gross', 'duplicate line', 'net mismatch'] as $case) {
    $v = $base;
    match ($case) {
        'unlinked' => $v['lines'][1]['SOURCE_TYPE'] = 'DESCOMPTE',
        'different enrollment' => $v['lines'][1]['SOURCE_ID'] = 11,
        'second gross' => $v['lines'][1]['TOTAL'] = '10.00',
        'duplicate line' => $v['lines'][1]['ID'] = 1,
        'net mismatch' => $v['invoice']['totals']['total'] = '84.99',
    };
    $r = $decision($v, $form);
    $check($case . ' still requires attribution review', $r['mutation_allowed'] === false);
}
$v = $base;
$v['lines'] = array_reverse($v['lines']);
$check('price/discount order does not change the plan', $decision($v, $form)['enrollment_allocations'] === $decision($base, $form)['enrollment_allocations']);
$v = $base;
foreach ($v['lines'] as $i => &$line) $line['ORDRE'] = $i + 1;
unset($line);
$v['lines'][] = ['ID'=>4,'ORDRE'=>4,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>11,'TOTAL'=>'50.00'];
$v['relations'][] = ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>11,'RELATION_TYPE'=>'ORIGIN'];
$v['invoice']['totals']['total'] = '135.00';
$r = $decision($v, array_replace($form,['amount'=>'90.00']));
$check('multi-enrollment discount partial delegates the split to locked SIF', $r['action'] === 'REGISTER_PAYMENT' && $r['derive_enrollment_order'] === true && $r['enrollment_allocations'] === []);
$r = $decision($v, array_replace($form,['amount'=>'135.00']));
$check('multi-enrollment net full receipt delegates exact shares to SIF', $r['action'] === 'REGISTER_PAYMENT' && $r['derive_enrollment_order'] === true);
$v['payments'] = [['UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'MANUAL','REFERENCIA_BANCARIA'=>'OTHER','IMPORT_ASSIGNAT'=>'40.00']];
$r = $decision($v, array_replace($form,['amount'=>'50.00']));
$check('following confirmed receipt also requires authoritative fund balances', $r['action'] === 'REGISTER_PAYMENT' && $r['derive_enrollment_order'] === true);
echo "UC002 explicit discount: $passed passed, 0 failed\n";
