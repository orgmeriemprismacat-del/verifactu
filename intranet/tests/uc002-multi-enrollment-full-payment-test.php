<?php

declare(strict_types=1);

// Offline projection contract, not a substitute for SIF's locked SQL checks.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $value, ?string $encoding = null): int
    {
        $n = iconv_strlen($value, $encoding ?: 'UTF-8');
        if ($n === false) {
            throw new RuntimeException('Invalid UTF-8 fixture');
        }
        return $n;
    }
}
require dirname(__DIR__) . '/SifPaymentWorkspace.php';

$ok = 0;
$failed = 0;
function multiCase(string $name, callable $test): void
{
    global $ok, $failed;
    try {
        $test();
        ++$ok;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        ++$failed;
        echo "FAIL {$name}: {$e->getMessage()}\n";
    }
}
function expectMulti(mixed $expected, mixed $actual): void
{
    if ($actual !== $expected) {
        throw new RuntimeException('expected '.var_export($expected, true)
            . ' got '.var_export($actual, true));
    }
}
function multiFixture(string $first = '60.00', string $second = '40.00'): array
{
    return [
        'invoice' => [
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'totals' => ['total' => '100.00'],
            'estat_cobrament' => 'PENDING',
            'emesa_abans_cobrament' => 1,
        ],
        'lines' => [
            ['UUID_FACTURA'=>'11111111-1111-4111-8111-111111111111',
                'ID'=>101, 'ORDRE'=>1, 'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>11, 'TOTAL'=>$first],
            ['UUID_FACTURA'=>'11111111-1111-4111-8111-111111111111',
                'ID'=>102, 'ORDRE'=>2, 'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>12, 'TOTAL'=>$second],
        ],
        'relations' => [
            ['SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>11, 'RELATION_TYPE'=>'ORIGIN', 'ID_FACTURA_LINIA'=>101],
            ['SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>12, 'RELATION_TYPE'=>'ORIGIN', 'ID_FACTURA_LINIA'=>102],
        ],
        'payments' => [],
    ];
}
function multiForm(string $amount = '100.00'): array
{
    return [
        'amount' => $amount, 'method' => 'MANUAL',
        'reference' => 'RECEIPT-GROUP-20261016',
        'movement_date' => date('Y-m-d'),
        'command_id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        'is_claim' => false, 'is_installment' => false,
    ];
}
function multiDecision(array $view, string $amount='100.00'): array
{
    return SifPaymentWorkspace::decide(
        SifPaymentWorkspace::projectInvoiceView($view), multiForm($amount)
    );
}
function multiBlocked(array $view, string $amount='100.00'): void
{
    $decision = multiDecision($view, $amount);
    expectMulti('REVIEW_ENROLLMENT_ATTRIBUTION', $decision['action']);
    expectMulti(false, $decision['mutation_allowed']);
    try {
        SifPaymentWorkspace::buildPaymentPayload(
            SifPaymentWorkspace::projectInvoiceView($view),
            multiForm($amount), 'operator-7'
        );
    } catch (LogicException $e) {
        return;
    }
    throw new RuntimeException('Unsafe multi-inscription CHARGE was created');
}

multiCase('two positive unique enrollment lines cover exact full invoice', function (): void {
    $d=multiDecision(multiFixture());
    expectMulti('REGISTER_PAYMENT', $d['action']);
    expectMulti(true, $d['mutation_allowed']);
    expectMulti([
        ['uuid_factura'=>'11111111-1111-4111-8111-111111111111', 'inscription_id'=>11, 'amount'=>'60.00', 'order'=>1],
        ['uuid_factura'=>'11111111-1111-4111-8111-111111111111', 'inscription_id'=>12, 'amount'=>'40.00', 'order'=>2],
    ], $d['enrollment_allocations']);
});
multiCase('full invoice payload retains one CHARGE and two fund destinations', function (): void {
    $payload=SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView(multiFixture()), multiForm(), 'operator-7'
    );
    expectMulti('100.00', $payload['amount']);
    expectMulti(1,count($payload['allocations']));
    expectMulti(2,count($payload['enrollment_allocations']));
    expectMulti('INVOICE_PAYMENT',$payload['allocations'][0]['allocation_type']);
    expectMulti('INTRANET|PAGAMENT|COMMAND:bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',$payload['idempotency_key']);
});
multiCase('two cents allocated independently without float', function (): void {
    $view=multiFixture('0.01','0.01');
    $view['invoice']['totals']['total']='0.02';
    $d=multiDecision($view,'0.02');
    expectMulti(['0.01','0.01'],array_column($d['enrollment_allocations'],'amount'));
});
multiCase('three enrollments with residual cent distributed per actual line', function (): void {
    $view=multiFixture('33.33','33.33');
    $view['lines'][]=['ID'=>103,'ORDRE'=>3,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>13,'TOTAL'=>'33.34'];
    $view['relations'][]=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>13,'RELATION_TYPE'=>'ORIGIN','ID_FACTURA_LINIA'=>103];
    $d=multiDecision($view);
    expectMulti(['33.33','33.33','33.34'],array_column($d['enrollment_allocations'],'amount'));
});
multiCase('PDO strings in line ids, money and order retain deterministic plan', function (): void {
    $v=multiFixture();
    foreach ($v['lines'] as &$l){$l['ID']=(string)$l['ID'];$l['SOURCE_ID']=(string)$l['SOURCE_ID'];$l['ORDRE']=(string)$l['ORDRE'];}unset($l);
    foreach ($v['relations'] as &$r){$r['ID_FACTURA_LINIA']=(string)$r['ID_FACTURA_LINIA'];$r['SOURCE_ID']=(string)$r['SOURCE_ID'];}unset($r);
    expectMulti([11,12],array_column(multiDecision($v)['enrollment_allocations'],'inscription_id'));
});
multiCase('trusted line order not an arbitrary browser-selected split', function (): void {
    $v=multiFixture();
    $v['lines'][0]['ORDRE']=2;
    $v['lines'][1]['ORDRE']=1;
    $form=multiForm();
    $form['enrollment_allocations']=[['inscription_id'=>11,'amount'=>'100.00']];
    $p=SifPaymentWorkspace::buildPaymentPayload(SifPaymentWorkspace::projectInvoiceView($v),$form,'operator-7');
    expectMulti([12,11],array_column($p['enrollment_allocations'],'inscription_id'));
    expectMulti(['40.00','60.00'],array_column($p['enrollment_allocations'],'amount'));
});

foreach (['40.00', '99.99'] as $partial) {
    multiCase('partial receipt requests locked server order ' . $partial, function () use ($partial): void {
        $context = SifPaymentWorkspace::projectInvoiceView(multiFixture());
        $payload = SifPaymentWorkspace::buildPaymentPayload($context, multiForm($partial), 'operator-7');
        expectMulti(true, $payload['derive_enrollment_order']);
        expectMulti(false, isset($payload['enrollment_allocations']));
    });
}
$invalid = [
    'overpaid invoice' => [static function (&$v):void {}, '100.01'],
    'prior confirmed installment' => [static function (&$v):void {$v['payments'][]=['TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT_ASSIGNAT'=>'10.00'];}, '90.00'],
    'pending payment cannot be ignored' => [static function (&$v):void {$v['payments'][]=['TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'PENDING','IMPORT_ASSIGNAT'=>'30.00'];}, '100.00'],
    'failed prior payment cannot be silently ignored' => [static function (&$v):void {$v['payments'][]=['TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'FAILED','IMPORT_ASSIGNAT'=>'30.00'];}, '100.00'],
    'discount with separate negative fiscal line' => [static function (&$v):void {$v['lines'][]=['ID'=>103,'ORDRE'=>3,'SOURCE_TYPE'=>'DESCOMPTE','TOTAL'=>'-10.00'];$v['invoice']['totals']['total']='90.00';}, '90.00'],
    'tax or non enrollment fiscal line' => [static function (&$v):void {$v['lines'][]=['ID'=>103,'ORDRE'=>3,'SOURCE_TYPE'=>'IVA','TOTAL'=>'5.00'];$v['invoice']['totals']['total']='105.00';}, '105.00'],
    'one line value not equal to invoice' => [static function (&$v):void {$v['lines'][1]['TOTAL']='39.99';}, '100.00'],
    'line value exceeds invoice total' => [static function (&$v):void {$v['lines'][1]['TOTAL']='100.01';}, '100.00'],
    'negative enrollment line' => [static function (&$v):void {$v['lines'][1]['TOTAL']='-40.00';}, '100.00'],
    'subcent line value' => [static function (&$v):void {$v['lines'][1]['TOTAL']='40.001';}, '100.00'],
    'float line value' => [static function (&$v):void {$v['lines'][1]['TOTAL']=40.00;}, '100.00'],
    'duplicate enrollment source' => [static function (&$v):void {$v['lines'][1]['SOURCE_ID']=11;$v['relations'][1]['SOURCE_ID']=11;}, '100.00'],
    'duplicate fiscal line id' => [static function (&$v):void {$v['lines'][1]['ID']=101;}, '100.00'],
    'duplicate line order' => [static function (&$v):void {$v['lines'][1]['ORDRE']=1;}, '100.00'],
    'missing line order' => [static function (&$v):void {unset($v['lines'][1]['ORDRE']);}, '100.00'],
    'source id with trailing text' => [static function (&$v):void {$v['lines'][1]['SOURCE_ID']='12foo';}, '100.00'],
    'linked relation line belongs to other enrollment' => [static function (&$v):void {$v['relations'][1]['ID_FACTURA_LINIA']=101;}, '100.00'],
    'orphan origin relation for extra enrollment' => [static function (&$v):void {$v['relations'][]=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>14,'RELATION_TYPE'=>'ORIGIN'];}, '100.00'],
    'line from different invoice UUID' => [static function (&$v):void {$v['lines'][1]['UUID_FACTURA']='22222222-2222-4222-8222-222222222222';}, '100.00'],
    'group flow must use dedicated shared receipt contract' => [static function (&$v):void {$v['relations'][]=['SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>100];}, '100.00'],
    'pack flow requires separate ownership evidence' => [static function (&$v):void {$v['relations'][]=['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>100];}, '100.00'],
    'company payer requires recipient verification' => [static function (&$v):void {$v['relations'][]=['SOURCE_TYPE'=>'EMPRESA','SOURCE_ID'=>100];}, '100.00'],
    'USOC participant has independent payer obligation' => [static function (&$v):void {$v['relations'][]=['SOURCE_TYPE'=>'USOC','SOURCE_ID'=>100];}, '100.00'],
];
foreach ($invalid as $name=>[$modify,$amount]) {
    multiCase('fail-closed '. $name, function () use($modify,$amount):void {
        $v=multiFixture();
        $modify($v);
        if ($amount === '100.01') {
            // Overpayment uses a different dedicated route by design.
            $d=multiDecision($v,$amount);
            expectMulti('ROUTE_UC104',$d['action']);
            return;
        }
        multiBlocked($v,$amount);
    });
}

multiCase('lost HTTP response after full multi-enrollment COMMIT may reuse same receipt', function (): void {
    $v=multiFixture();
    $v['payments']=[[ 'UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
        'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'MANUAL',
        'REFERENCIA_BANCARIA'=>'RECEIPT-GROUP-20261016','IMPORT_ASSIGNAT'=>'100.00' ]];
    $context=SifPaymentWorkspace::projectInvoiceView($v);
    expectMulti('0.00',$context['financial']['outstanding']);
    $decision=SifPaymentWorkspace::decide($context,multiForm());
    expectMulti(true,$decision['replay_candidate']);
    expectMulti('REGISTER_PAYMENT',$decision['action']);
    $payload=SifPaymentWorkspace::buildPaymentPayload($context,multiForm(),'operator-7');
    expectMulti(['60.00','40.00'],array_column($payload['enrollment_allocations'],'amount'));
});
multiCase('multi-enrollment replay cannot infer fund plan from unrelated prior CHARGE', function (): void {
    $v=multiFixture();
    $v['payments']=[[ 'UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
        'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'MANUAL',
        'REFERENCIA_BANCARIA'=>'OTHER-RECEIPT','IMPORT_ASSIGNAT'=>'100.00' ]];
    $decision=multiDecision($v);
    expectMulti('ROUTE_UC104',$decision['action']);
});
multiCase('multi-receipt replay asks SIF for the original split rather than repartitioning', function (): void {
    $v=multiFixture();
    $v['payments']=[
        ['UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
          'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'MANUAL',
          'REFERENCIA_BANCARIA'=>'RECEIPT-GROUP-20261016','IMPORT_ASSIGNAT'=>'60.00'],
        ['UUID_PAYMENT'=>'44444444-4444-4444-8444-444444444444',
          'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'MANUAL',
          'REFERENCIA_BANCARIA'=>'OTHER-RECEIPT','IMPORT_ASSIGNAT'=>'40.00'],
    ];
    $decision=multiDecision($v,'60.00');
    expectMulti('REGISTER_PAYMENT',$decision['action']);
    expectMulti(true, $decision['derive_enrollment_order']);
    expectMulti([], $decision['enrollment_allocations']);
});

multiCase('direct line alone is insufficient for installment without exact ORIGIN', function (): void {
    $v=multiFixture();
    $v['relations']=[];
    $v['lines']=[$v['lines'][0]];
    $v['invoice']['totals']['total']='60.00';
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    expectMulti([11],$ctx['enrollment_ids']);
    expectMulti([],$ctx['installment_enrollment_ids']);
    $form=multiForm('20.00');$form['is_installment']=true;
    try {SifPaymentWorkspace::buildPaymentPayload($ctx,$form,'operator-7');}
    catch (InvalidArgumentException $e) {return;}
    throw new RuntimeException('Installment accepted without required fact_rels ORIGIN');
});
multiCase('installment without any SIF enrollment link denies arbitrary client target', function (): void {
    $v=multiFixture();$v['relations']=[];
    foreach ($v['lines'] as &$l) {$l['SOURCE_TYPE']='PRODUCTE';}unset($l);
    $form=multiForm('20.00');$form['is_installment']=true;$form['inscription_id']=11;
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    expectMulti([],$ctx['enrollment_ids']);
    try { SifPaymentWorkspace::buildPaymentPayload($ctx,$form,'operator-7'); }
    catch (InvalidArgumentException $e) {return;}
    throw new RuntimeException('An enrollment not proven by SIF was accepted');
});
foreach (['malformed relation'=>'relations','malformed direct line'=>'lines'] as $label=>$field) {
    multiCase('installment rejects '.$label.' instead of coercing to ID 11', function () use ($field): void {
        $v=multiFixture();
        if ($field==='relations'){$v['relations'][0]['SOURCE_ID']='11text';}
        else{$v['lines'][0]['SOURCE_ID']='11text';}
        $ctx=SifPaymentWorkspace::projectInvoiceView($v);
        expectMulti([],$ctx['enrollment_ids']);
        $form=multiForm('20.00');$form['is_installment']=true;$form['inscription_id']=11;
        try {SifPaymentWorkspace::buildPaymentPayload($ctx,$form,'operator-7');}
        catch (InvalidArgumentException $e){return;}
        throw new RuntimeException('Malformed SIF source ID was used for installment');
    });
}
multiCase('installment selected ID must belong to projected SIF lines or relations', function (): void {
    $ctx=SifPaymentWorkspace::projectInvoiceView(multiFixture());
    expectMulti([11,12],$ctx['enrollment_ids']);
    $form=multiForm('20.00');$form['is_installment']=true;$form['inscription_id']=99;
    try {SifPaymentWorkspace::buildPaymentPayload($ctx,$form,'operator-7');}
    catch (InvalidArgumentException $e){return;}
    throw new RuntimeException('External enrollment permitted');
});

multiCase('installment requires ORIGIN and rejects relation type NULL', function (): void {
    $v=multiFixture();
    $v['relations'][0]['RELATION_TYPE']=null;
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    expectMulti([12],$ctx['installment_enrollment_ids']);
    $form=multiForm('20.00');$form['is_installment']=true;$form['inscription_id']=11;
    try {SifPaymentWorkspace::buildPaymentPayload($ctx,$form,'operator-7');}
    catch (InvalidArgumentException $e) {return;}
    throw new RuntimeException('Null ORIGIN admitted for installment');
});
multiCase('installment refuses relation for another invoice', function (): void {
    $v=multiFixture();
    $v['relations'][0]['UUID_FACTURA']='22222222-2222-4222-8222-222222222222';
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    expectMulti([],$ctx['installment_enrollment_ids']);
    $form=multiForm('20.00');$form['is_installment']=true;$form['inscription_id']=11;
    try {SifPaymentWorkspace::buildPaymentPayload($ctx,$form,'operator-7');}
    catch (InvalidArgumentException $e) {return;}
    throw new RuntimeException('Cross-invoice origin permitted');
});
multiCase('installment accepted when ORIGIN relation belongs to this invoice', function (): void {
    $v=multiFixture();
    foreach ($v['relations'] as &$r){$r['UUID_FACTURA']=$v['invoice']['uuid_factura'];}unset($r);
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    expectMulti([11,12],$ctx['installment_enrollment_ids']);
    $form=multiForm('20.00');$form['is_installment']=true;$form['inscription_id']=12;
    $p=SifPaymentWorkspace::buildPaymentPayload($ctx,$form,'operator-7');
    expectMulti(12,$p['inscription_id']);
});

printf("UC002 full-only multi-enrollment plan: %d passed, %d failed\n",$ok,$failed);
exit($failed===0 && $ok>0?0:1);
