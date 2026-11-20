<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/IntranetNoticeEconomicPolicy.php';

function readFixture(int $id = 123): array
{
    return [
        'ok'=>true, 'read_only'=>true, 'projection'=>'FULL',
        'person'=>['anchor_enrollment_id'=>$id, 'enrollment_ids'=>[$id]],
        'invoices'=>[['invoice'=>['uuid_factura'=>'invoice-1'], 'lines'=>[
            ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>$id],
        ]]],
        'fact_rels'=>[['UUID_FACTURA'=>'invoice-1','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>$id]],
        'invoice_outstanding'=>[[
            'uuid_factura'=>'invoice-1', 'total'=>'100.00',
            'net_allocated'=>'40.00', 'outstanding'=>'60.00'
        ]],
        'pending_review'=>[
            'payment_transactions'=>[], 'payment_actions'=>[],
            'reconciliation_items'=>[], 'credit_balances'=>[], 'ledger_integrity'=>[]
        ],
        'invoice_rectifications'=>[], 'fund_movements'=>[], 'credit_balances'=>[],
        'refunds'=>[], 'enrollment_transfers'=>[],
        'fund_balances'=>[['id_insc'=>$id,'available_amount'=>'0.00','integrity_status'=>'OK']],
    ];
}
$cases = [];
$base = readFixture();
$cases[] = ['pending exact matrícula', $base, 'PENDING', '60.00'];
$zero = $base;
$zero['invoice_outstanding'][0]['net_allocated'] = '100.00';
$zero['invoice_outstanding'][0]['outstanding'] = '0.00';
$cases[] = ['covered exact matrícula', $zero, 'COVERED', '0.00'];
$other = $base; $other['fact_rels'][0]['SOURCE_ID'] = 999;
$cases[] = ['other enrollment', $other, 'REVIEW', null];
$shared = $base;
$shared['fact_rels'][] = ['UUID_FACTURA'=>'invoice-1','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>999];
$cases[] = ['shared invoice', $shared, 'REVIEW', null];
$sharedLines = $base;
$sharedLines['invoices'][0]['lines'][] = ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>999];
$cases[] = ['another enrollment line', $sharedLines, 'REVIEW', null];
$unknownLine = $base;
$unknownLine['invoices'][0]['lines'][] = ['SOURCE_TYPE'=>'DESCOMPTE','SOURCE_ID'=>123];
$cases[] = ['ambiguous discount line', $unknownLine, 'REVIEW', null];
$missingLines = $base;
unset($missingLines['invoices'][0]['lines']);
$cases[] = ['missing invoice lines', $missingLines, 'REVIEW', null];
$ambiguous = $base; $ambiguous['fact_rels'][0]['SOURCE_TYPE'] = 'GRUP';
$cases[] = ['non enrollment relation', $ambiguous, 'REVIEW', null];
$pending = $base; $pending['pending_review']['payment_actions'] = [['type'=>'PENDING']];
$cases[] = ['pending action', $pending, 'REVIEW', null];
$rectified = $base; $rectified['invoice_rectifications'] = [['uuid'=>'rect']];
$cases[] = ['rectification', $rectified, 'REVIEW', null];
$transfer = $base; $transfer['fund_movements'] = [['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER']];
$cases[] = ['fund transfer', $transfer, 'REVIEW', null];
$credit = $base; $credit['credit_balances'] = [['ESTAT'=>'ACTIVE']];
$cases[] = ['credit', $credit, 'REVIEW', null];
$refund = $base; $refund['refunds'] = [['TIPUS_MOVIMENT'=>'REFUND']];
$cases[] = ['refund', $refund, 'REVIEW', null];
$fund = $base; $fund['fund_balances'][0]['available_amount'] = '2.00';
$cases[] = ['available fund', $fund, 'REVIEW', null];
$badMoney = $base; $badMoney['invoice_outstanding'][0]['outstanding'] = '60.005';
$cases[] = ['imprecise money', $badMoney, 'REVIEW', null];
$badRelation = $base; $badRelation['fact_rels'] = [];
$cases[] = ['invoice no relation', $badRelation, 'REVIEW', null];
$badInvoice = $base; $badInvoice['invoice_outstanding'] = [];
$cases[] = ['invoice no outstanding', $badInvoice, 'REVIEW', null];
$minimal = $base; $minimal['projection'] = 'MINIMAL';
$cases[] = ['minimal scope not enough', $minimal, 'REVIEW', null];
$notRead = $base; $notRead['read_only'] = false;
$cases[] = ['not readonly', $notRead, 'REVIEW', null];
$notOk = $base; $notOk['ok'] = false;
$cases[] = ['upstream unavailable', $notOk, 'REVIEW', null];
$empty = $base; unset($empty['pending_review']);
$cases[] = ['missing safety metadata', $empty, 'REVIEW', null];
$multiple = $base;
$multiple['invoices'][] = ['invoice'=>['uuid_factura'=>'invoice-2'],'lines'=>[
    ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>123],
]];
$multiple['invoice_outstanding'][] = [
    'uuid_factura'=>'invoice-2','total'=>'20.00','net_allocated'=>'0.00','outstanding'=>'20.00'
];
$multiple['fact_rels'][] = ['UUID_FACTURA'=>'invoice-2','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>123];
$cases[] = ['multiple exclusive installments', $multiple, 'PENDING', '80.00'];
$otherCourse = $base;
$otherCourse['person']['enrollment_ids'][] = 999;
$otherCourse['invoices'][] = ['invoice'=>['uuid_factura'=>'invoice-2'], 'lines'=>[
    ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>999],
]];
$otherCourse['fact_rels'][] = ['UUID_FACTURA'=>'invoice-2','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>999];
$otherCourse['invoice_outstanding'][] = [
    'uuid_factura'=>'invoice-2','total'=>'99.00','net_allocated'=>'0.00','outstanding'=>'99.00'
];
$otherCourse['fund_balances'][] = ['id_insc'=>999,'available_amount'=>'0.00','integrity_status'=>'OK'];
$cases[] = ['person has a separate second course', $otherCourse, 'PENDING', '60.00'];


foreach ($cases as [$title,$read,$status,$amount]) {
    $actual = IntranetNoticeEconomicPolicy::assess(123, $read);
    if ($actual['status'] !== $status || $actual['amount_due'] !== $amount
        || $actual['payment_instructions_allowed'] !== ($status === 'PENDING')) {
        fwrite(STDERR, 'FAIL: ' . $title . ' => ' . json_encode($actual) . PHP_EOL);
        exit(1);
    }
    echo 'PASS: ' . $title . PHP_EOL;
}
echo count($cases) . ' checks PASS (pure, without DB/SMTP/SIF)' . PHP_EOL;
