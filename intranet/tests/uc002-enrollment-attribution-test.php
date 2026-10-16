<?php

declare(strict_types=1);

/**
 * UC-002 offline: the intranet adapter may derive a plan only from a single
 * immutable SIF invoice line. This DOES NOT substitute the SIF's locked SQL
 * revalidation or authorize removing the 503 cutover gates.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

// Local CI installations without mbstring can exercise the ASCII fixtures.
// On configured application hosts PHP's native mb_strlen is used instead.
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $text, ?string $encoding = null): int
    {
        $len = iconv_strlen($text, $encoding ?: 'UTF-8');
        if ($len === false) {
            throw new RuntimeException('Invalid UTF-8 fixture');
        }
        return $len;
    }
}

require dirname(__DIR__) . '/SifPaymentWorkspace.php';

$passed = 0;
$failed = 0;
function uc002Run(string $name, callable $test): void
{
    global $passed, $failed;
    try {
        $test();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        ++$failed;
        echo "FAIL {$name}: {$e->getMessage()}\n";
    }
}
function uc002Same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('expected ' . var_export($expected, true)
            . ' got ' . var_export($actual, true));
    }
}
function uc002Rejected(callable $action): void
{
    try {
        $action();
    } catch (InvalidArgumentException|LogicException $e) {
        return;
    }
    throw new RuntimeException('Invalid plan/payload was not rejected');
}
function uc002Source(string $total = '100.00'): array
{
    return [
        'invoice' => [
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'emesa_abans_cobrament' => 1,
            'estat_cobrament' => 'PENDING',
            'totals' => ['total' => $total],
        ],
        'lines' => [[
            'ID' => 1001, 'ORDRE' => 1, 'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => 10, 'TOTAL' => $total,
        ]],
        'relations' => [[
            'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10,
            'RELATION_TYPE' => 'ORIGIN', 'ID_FACTURA_LINIA' => 1001,
        ]],
        'payments' => [],
    ];
}
function uc002Form(string $amount = '40.00'): array
{
    return [
        'command_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'method' => 'MANUAL',
        'reference' => 'PAYMENT-BANK-REFERENCE-001',
        'movement_date' => date('Y-m-d'),
        'amount' => $amount,
        'is_claim' => false,
        'is_installment' => false,
    ];
}
function uc002Decision(array $view, string $amount = '40.00'): array
{
    return SifPaymentWorkspace::decide(SifPaymentWorkspace::projectInvoiceView($view), uc002Form($amount));
}

uc002Run('single course enrollment builds one deterministic plan', function (): void {
    $decision = uc002Decision(uc002Source());
    uc002Same(true, $decision['mutation_allowed']);
    uc002Same('REGISTER_PAYMENT', $decision['action']);
    uc002Same([[
        'uuid_factura' => '11111111-1111-4111-8111-111111111111',
        'inscription_id' => 10, 'amount' => '40.00', 'order' => 1,
    ]], $decision['enrollment_allocations']);
});
uc002Run('single enrollment payload includes trusted plan with same payment amount', function (): void {
    $payload = SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView(uc002Source()),
        uc002Form('40.00'),
        'actor-7'
    );
    uc002Same('40.00', $payload['amount']);
    uc002Same('40.00', $payload['allocations'][0]['amount']);
    uc002Same('40.00', $payload['enrollment_allocations'][0]['amount']);
    uc002Same(10, $payload['enrollment_allocations'][0]['inscription_id']);
    uc002Same('INVOICE_PAYMENT', $payload['allocations'][0]['allocation_type']);
    uc002Same('INTRANET|PAGAMENT|COMMAND:aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $payload['idempotency_key']);
});
uc002Run('40 paid earlier leaves 60 for same immutable line', function (): void {
    $view = uc002Source();
    $view['payments'] = [[
        'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED', 'IMPORT_ASSIGNAT' => '40.00',
    ]];
    $ctx = SifPaymentWorkspace::projectInvoiceView($view);
    uc002Same('60.00', $ctx['financial']['outstanding']);
    $payload = SifPaymentWorkspace::buildPaymentPayload($ctx, uc002Form('60.00'), 'actor-7');
    uc002Same('60.00', $payload['enrollment_allocations'][0]['amount']);
});
uc002Run('single direct invoice line without fact_rels still derives authoritative ID', function (): void {
    $view = uc002Source();
    $view['relations'] = [];
    uc002Same(10, uc002Decision($view)['enrollment_allocations'][0]['inscription_id']);
});
uc002Run('linked fact_rels line is accepted when direct source type differs', function (): void {
    $view = uc002Source();
    $view['lines'][0]['SOURCE_TYPE'] = 'CURS';
    $view['lines'][0]['SOURCE_ID'] = 999;
    uc002Same(10, uc002Decision($view)['enrollment_allocations'][0]['inscription_id']);
});
uc002Run('line ID and source ID PDO numeric strings are supported', function (): void {
    $view = uc002Source();
    $view['lines'][0]['ID'] = '1001';
    $view['lines'][0]['SOURCE_ID'] = '10';
    $view['relations'][0]['SOURCE_ID'] = '10';
    $view['relations'][0]['ID_FACTURA_LINIA'] = '1001';
    uc002Same(10, uc002Decision($view)['enrollment_allocations'][0]['inscription_id']);
});
uc002Run('browser forged enrollment allocation is ignored', function (): void {
    $form = uc002Form();
    $form['enrollment_allocations'] = [[
        'uuid_factura' => '22222222-2222-4222-8222-222222222222',
        'inscription_id' => 99, 'amount' => '40.00', 'order' => 1,
    ]];
    $result = SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView(uc002Source()), $form, 'actor-7'
    );
    uc002Same(10, $result['enrollment_allocations'][0]['inscription_id']);
    uc002Same('11111111-1111-4111-8111-111111111111', $result['enrollment_allocations'][0]['uuid_factura']);
});
uc002Run('identical command replay builds identical payload', function (): void {
    $ctx = SifPaymentWorkspace::projectInvoiceView(uc002Source());
    $a = SifPaymentWorkspace::buildPaymentPayload($ctx, uc002Form(), 'actor-7');
    $b = SifPaymentWorkspace::buildPaymentPayload($ctx, uc002Form(), 'actor-7');
    uc002Same($a, $b);
});

$invalid = [
    'two enrollments' => function (array &$v): void { $v['relations'][] = ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>11,'RELATION_TYPE'=>'ORIGIN']; },
    'two lines' => function (array &$v): void { $v['lines'][] = ['ID'=>1002,'ORDRE'=>2,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>10,'TOTAL'=>'1.00']; },
    'negative discount separate line' => function (array &$v): void { $v['invoice']['totals']['total']='90.00';$v['lines'][]=['ID'=>1002,'ORDRE'=>2,'SOURCE_TYPE'=>'DESCOMPTE','TOTAL'=>'-10.00']; },
    'different invoice total' => function (array &$v): void { $v['invoice']['totals']['total']='90.00'; },
    'different linked line' => function (array &$v): void { $v['lines'][0]['SOURCE_TYPE']='CURS';$v['relations'][0]['ID_FACTURA_LINIA']=9999; },
    'origin mismatch with invoice line' => function (array &$v): void { $v['relations'][0]['SOURCE_ID']=11; },
    'malformed relation ID' => function (array &$v): void { $v['relations'][0]['SOURCE_ID']='10foo'; },
    'malformed direct line ID' => function (array &$v): void { $v['lines'][0]['SOURCE_ID']='10foo'; },
    'missing invoice line ID' => function (array &$v): void { unset($v['lines'][0]['ID']); },
    'missing line metadata' => function (array &$v): void { $v['lines']=[]; },
    'missing line total' => function (array &$v): void { unset($v['lines'][0]['TOTAL']); },
    'subcent line total' => function (array &$v): void { $v['lines'][0]['TOTAL']='100.001'; },
    'invalid line amount' => function (array &$v): void { $v['lines'][0]['TOTAL']='corrupt'; },
    'group context' => function (array &$v): void { $v['relations'][]=['SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>100]; },
    'pack context' => function (array &$v): void { $v['relations'][]=['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>100]; },
    'USOC context' => function (array &$v): void { $v['relations'][]=['SOURCE_TYPE'=>'USOC','SOURCE_ID'=>100]; },
    'company context' => function (array &$v): void { $v['relations'][]=['SOURCE_TYPE'=>'EMPRESA','SOURCE_ID'=>100]; },
];
foreach ($invalid as $label=>$change) {
    uc002Run('ambiguous attribution blocked: '.$label, function () use ($change): void {
        $view = uc002Source();
        $change($view);
        $decision = uc002Decision($view);
        uc002Same('REVIEW_ENROLLMENT_ATTRIBUTION', $decision['action']);
        uc002Same(false, $decision['mutation_allowed']);
        uc002Rejected(fn()=>SifPaymentWorkspace::buildPaymentPayload(
            SifPaymentWorkspace::projectInvoiceView($view), uc002Form(), 'actor-7'
        ));
    });
}
uc002Run('non enrollment invoice is unaffected (no fabricated attribution)', function (): void {
    $view=uc002Source();
    $view['relations']=[];
    $view['lines'][0]['SOURCE_TYPE']='PRODUCTE';
    $view['lines'][0]['SOURCE_ID']=88;
    $payload=SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView($view),uc002Form(),'actor-7'
    );
    uc002Same(false, array_key_exists('enrollment_allocations', $payload));
});
uc002Run('installment remains a distinct exactly-one invoice allocation contract', function (): void {
    $form=uc002Form();
    $form['is_installment']=true;
    $form['inscription_id']=10;
    $payload=SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView(uc002Source()),$form,'actor-7'
    );
    uc002Same('INSTALLMENT_PAYMENT', $payload['allocations'][0]['allocation_type']);
    uc002Same(10, $payload['inscription_id']);
    uc002Same(false, array_key_exists('enrollment_allocations', $payload));
});
uc002Run('explicit installment outside invoice relation is rejected', function (): void {
    $form=uc002Form();
    $form['is_installment']=true;
    $form['inscription_id']=99;
    uc002Rejected(fn()=>SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView(uc002Source()),$form,'actor-7'
    ));
});
uc002Run('partial installment accepts sole enrollment without user-selected id', function (): void {
    $form=uc002Form();
    $form['is_installment']=true;
    $payload=SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView(uc002Source()),$form,'actor-7'
    );
    uc002Same(10, $payload['inscription_id']);
});
uc002Run('malformed installment enrollment id rejected without truncation', function (): void {
    $form=uc002Form();
    $form['is_installment']=true;
    $form['inscription_id']='10xxx';
    uc002Rejected(fn()=>SifPaymentWorkspace::buildPaymentPayload(
        SifPaymentWorkspace::projectInvoiceView(uc002Source()),$form,'actor-7'
    ));
});
foreach (['is_claim','is_installment'] as $flag) {
    foreach (['1',1,'true',[],null] as $wrong) {
        uc002Run('non-boolean '.$flag.' denied: '.json_encode($wrong), function () use ($flag,$wrong): void {
            $form=uc002Form();
            $form[$flag]=$wrong;
            uc002Rejected(fn()=>SifPaymentWorkspace::decide(
                SifPaymentWorkspace::projectInvoiceView(uc002Source()),$form
            ));
        });
    }
}
uc002Run('claim remains routed without mutation regardless of invoice line', function (): void {
    $form=uc002Form();
    $form['is_claim']=true;
    $decision=SifPaymentWorkspace::decide(SifPaymentWorkspace::projectInvoiceView(uc002Source()),$form);
    uc002Same('ROUTE_CLAIM_PAYMENT',$decision['action']);
    uc002Same(false,$decision['mutation_allowed']);
});

uc002Run('confirmed receipt replay after full payment is allowed only as candidate', function (): void {
    $view = uc002Source();
    $view['payments'] = [[
        'UUID_PAYMENT' => '33333333-3333-4333-8333-333333333333',
        'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE',
        'METODE' => 'MANUAL', 'IMPORT_ASSIGNAT' => '100.00',
        'REFERENCIA_BANCARIA' => 'PAYMENT-BANK-REFERENCE-001',
    ]];
    $context = SifPaymentWorkspace::projectInvoiceView($view);
    uc002Same('0.00', $context['financial']['outstanding']);
    $form = uc002Form('100.00');
    $decision = SifPaymentWorkspace::decide($context, $form);
    uc002Same('REGISTER_PAYMENT', $decision['action']);
    uc002Same(true, $decision['replay_candidate']);
    uc002Same(true, $decision['mutation_allowed']);
    $payload = SifPaymentWorkspace::buildPaymentPayload($context, $form, 'actor-7');
    uc002Same('100.00', $payload['enrollment_allocations'][0]['amount']);
});
$replayInvalid = [
    'different reference' => function (array &$v, array &$f): void { $f['reference']='DIFFERENT'; },
    'different amount' => function (array &$v, array &$f): void { $v['payments'][0]['IMPORT_ASSIGNAT']='99.99'; },
    'different payment method' => function (array &$v, array &$f): void { $v['payments'][0]['METODE']='TRANSFERENCIA'; },
    'missing UUID' => function (array &$v, array &$f): void { unset($v['payments'][0]['UUID_PAYMENT']); },
    'missing reference' => function (array &$v, array &$f): void { unset($v['payments'][0]['REFERENCIA_BANCARIA']); },
    'extra duplicate row' => function (array &$v, array &$f): void { $v['payments'][]=$v['payments'][0]; },
];
foreach ($replayInvalid as $label=>$change) {
    uc002Run('overpayment not interpreted as replay: '.$label, function () use ($change, $label): void {
        $view=uc002Source();
        $view['payments']=[[ 
            'UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
            'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE',
            'METODE'=>'MANUAL','IMPORT_ASSIGNAT'=>'100.00',
            'REFERENCIA_BANCARIA'=>'PAYMENT-BANK-REFERENCE-001',
        ]];
        $form=uc002Form('100.00');
        $change($view,$form);
        $decision=SifPaymentWorkspace::decide(SifPaymentWorkspace::projectInvoiceView($view),$form);
        $expected = in_array($label, ['different reference', 'missing reference'], true)
            ? 'ROUTE_UC104' : 'REVIEW_RECEIPT_CONFLICT';
        uc002Same($expected,$decision['action']);
        uc002Same(false,$decision['mutation_allowed']);
    });
}
foreach (['PENDING' => ['ESTAT' => 'PENDING'], 'REFUND' => ['TIPUS_MOVIMENT' => 'REFUND'],
         'DIFFERENT_BANK' => ['BANK_NAME' => 'other'],
         'DIFFERENT_AMOUNT' => ['IMPORT_ASSIGNAT' => '99.99']] as $label => $changes) {
    uc002Run('matching receipt with conflicting state/terms blocked: ' . $label, function () use ($changes): void {
        $row = [
            'UUID_PAYMENT' => '33333333-3333-4333-8333-333333333333',
            'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE',
            'METODE' => 'TRANSFERENCIA', 'BANK_NAME' => 'Banc 1',
            'IMPORT_ASSIGNAT' => '100.00',
            'REFERENCIA_BANCARIA' => 'PAYMENT-BANK-REFERENCE-001',
        ];
        $view = uc002Source();
        $view['payments'] = [array_merge($row, $changes)];
        $form = uc002Form('100.00');
        $form['method'] = 'TRANSFERENCIA';
        $form['bank'] = 'Banc 1';
        $decision = SifPaymentWorkspace::decide(SifPaymentWorkspace::projectInvoiceView($view), $form);
        uc002Same('REVIEW_RECEIPT_CONFLICT', $decision['action']);
        uc002Same(false, $decision['mutation_allowed']);
    });
}
uc002Run('corrupt confirmed receipt amount blocks before any decision', function (): void {
    $view=uc002Source();
    $view['payments']=[[
        'UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
        'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE',
        'METODE'=>'MANUAL','IMPORT_ASSIGNAT'=>'invalid',
        'REFERENCIA_BANCARIA'=>'PAYMENT-BANK-REFERENCE-001',
    ]];
    uc002Rejected(fn() => uc002Decision($view, '100.00'));
});

uc002Run('bank transfer replay requires same bank and method', function (): void {
    $view=uc002Source();
    $view['payments']=[[
        'UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
        'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE',
        'METODE'=>'TRANSFERENCIA','IMPORT_ASSIGNAT'=>'100.00',
        'REFERENCIA_BANCARIA'=>'PAYMENT-BANK-REFERENCE-001',
        'BANK_NAME'=>'Banc 1',
    ]];
    $form=uc002Form('100.00');
    $form['method']='TRANSFERENCIA';$form['bank']='Banc 1';
    $context=SifPaymentWorkspace::projectInvoiceView($view);
    uc002Same(true, SifPaymentWorkspace::decide($context,$form)['replay_candidate']);
    $form['bank']='Banc 2';
    uc002Same('REVIEW_RECEIPT_CONFLICT',SifPaymentWorkspace::decide($context,$form)['action']);
});
uc002Run('cannot replay an existing receipt larger than invoice total', function (): void {
    $view=uc002Source();
    $view['payments']=[[
        'UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
        'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE',
        'METODE'=>'MANUAL','IMPORT_ASSIGNAT'=>'101.00',
        'REFERENCIA_BANCARIA'=>'PAYMENT-BANK-REFERENCE-001',
    ]];
    $decision=SifPaymentWorkspace::decide(
        SifPaymentWorkspace::projectInvoiceView($view),uc002Form('101.00')
    );
    uc002Same('ROUTE_UC104',$decision['action']);
});
uc002Run('after unrelated confirmed payment, only same receipt can be replayed', function (): void {
    $view=uc002Source();
    $view['payments']=[
        ['UUID_PAYMENT'=>'33333333-3333-4333-8333-333333333333',
         'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'MANUAL',
         'IMPORT_ASSIGNAT'=>'60.00','REFERENCIA_BANCARIA'=>'PAYMENT-BANK-REFERENCE-001'],
        ['UUID_PAYMENT'=>'44444444-4444-4444-8444-444444444444',
         'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'MANUAL',
         'IMPORT_ASSIGNAT'=>'40.00','REFERENCIA_BANCARIA'=>'ANOTHER-RECEIPT'],
    ];
    $decision=SifPaymentWorkspace::decide(
        SifPaymentWorkspace::projectInvoiceView($view),uc002Form('60.00')
    );
    uc002Same(true,$decision['replay_candidate']);
});

printf("UC002 source-backed enrollment attribution: %d passed, %d failed\n",$passed,$failed);
exit($failed!==0 || $passed===0 ? 1 : 0);
