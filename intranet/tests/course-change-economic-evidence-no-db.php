<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/IntranetCourseChangeEconomicEvidence.php';

function checkCourseChangeEvidence(bool $ok): void
{
    if (!$ok) throw new RuntimeException('Unexpected course change evidence');
}

$fixture = [
    'ok' => true, 'read_only' => true, 'projection' => 'FULL',
    'person' => ['anchor_enrollment_id' => 7],
    'enrollments' => [['ID' => 7, 'DNI' => 'TEST'], ['ID' => 8, 'DNI' => 'TEST']],
    'invoices' => [],
    'fact_rels' => [['UUID_FACTURA' => 'A', 'SOURCE_TYPE' => 'ENROLLMENT', 'SOURCE_ID' => '7']],
    'invoice_rectifications' => [['UUID_FACTURA_RECTIFICADA' => 'A', 'UUID_FACTURA_RECTIFICATIVA' => 'R']],
    'payments' => [
        ['UUID_PAYMENT' => 'P', 'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '90.00'],
        ['UUID_PAYMENT' => 'Q', 'ESTAT' => 'PENDING', 'TIPUS_MOVIMENT' => 'REFUND'],
    ],
    'payment_allocations' => [
        ['UUID_PAYMENT' => 'P', 'UUID_FACTURA' => 'A', 'IMPORT_ASSIGNAT' => '10.00'],
        ['UUID_PAYMENT' => 'P', 'UUID_FACTURA' => 'OTHER', 'IMPORT_ASSIGNAT' => '80.00'],
        ['UUID_PAYMENT' => 'Q', 'UUID_FACTURA' => 'A', 'IMPORT_ASSIGNAT' => '5.00'],
    ],
];
foreach (['A', 'R', 'B', 'OTHER'] as $index=>$key) {
    $fixture['invoices'][] = [
        'invoice' => ['uuid_factura' => $key, 'num_visible' => $key, 'tipus_factura' => $key === 'R' ? 'R1' : 'F1',
            'is_historical' => $key === 'A', 'totals' => ['total' => $key === 'R' ? '-5.00' : '100.00']],
        'lines' => $key === 'R' ? [] : [['ID'=>$index+1,'UUID_FACTURA'=>$key,'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => $key === 'OTHER' ? 8 : 7,
                'CONCEPTE'=>'Curs','TOTAL'=>'100.00']],
    ];
}
$project = static fn(array $data): array => IntranetCourseChangeEconomicEvidence::project($data, 7, 'TEST');
$result = $project($fixture);
checkCourseChangeEvidence(($result['status']??null)==='DOCUMENTS_ONLY'&&is_array($result['rows']??null));
$rows = array_column($result['rows'], null, 'number');
checkCourseChangeEvidence(count($rows) === 3 && isset($rows['B']) && !isset($rows['OTHER']));
checkCourseChangeEvidence($result['incomplete'] && $rows['A']['historical'] && $rows['R']['corrects'] === ['A']);
checkCourseChangeEvidence($rows['A']['allocations'] === [['type' => 'CHARGE', 'amount' => '10.00']]);
foreach ([['projection' => 'MINIMAL'], ['person' => ['anchor_enrollment_id' => 8]],
    ['enrollments' => [['ID' => 7, 'DNI' => 'OTHER']]], ['invoices' => []], ['read_only' => false]] as $override) {
    checkCourseChangeEvidence($project($override + $fixture) === ['status' => 'REVIEW']);
}
$fixture['invoices'][0]['lines'][0]+=['CONCEPTE'=>'Curs','TOTAL'=>'100.00','DESC_MOTIU_INTERN'=>'private'];
$fixture['invoices'][0]['documents']=[
    ['UUID_FACTURA'=>'A','ID'=>1,'TIPUS'=>'PDF','ESTAT'=>'READY'],
    ['UUID_FACTURA'=>'A','ID'=>2,'TIPUS'=>'XML','ESTAT'=>'READY'],
];
$doc=$project($fixture)['rows'][0];
checkCourseChangeEvidence($doc['pdf']===[1] && $doc['lines']===[['label'=>'Curs','amount'=>'100.00']]);
$fixture['invoices'][0]['lines'][]=['ID'=>5,'UUID_FACTURA'=>'A','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>8,'CONCEPTE'=>'other','TOTAL'=>'30.00'];
$doc=$project($fixture)['rows'][0];
checkCourseChangeEvidence(!$doc['exclusive'] && !$doc['pdf'] && count($doc['lines'])===1);

// No document scope is not a payment assertion. Other enrollment documents
// must not require a fictitious invoice to confirm a course-change intent.
$empty=$fixture;
$empty['fact_rels']=[];
$empty['invoices']=[$fixture['invoices'][3]];
checkCourseChangeEvidence($project($empty) === ['status'=>'NO_DOCUMENTS','incomplete'=>false,'rows'=>[]]);
$empty['fact_rels']=[['UUID_FACTURA'=>'MISSING','SOURCE_TYPE'=>'ENROLLMENT','SOURCE_ID'=>'7']];
checkCourseChangeEvidence($project($empty) === ['status'=>'REVIEW']);

foreach ([['ID'=>null],['UUID_FACTURA'=>'OTHER']] as $patch) {
    $bad=$fixture;$bad['invoices'][0]['lines'][0]=array_replace($bad['invoices'][0]['lines'][0],$patch);
    checkCourseChangeEvidence($project($bad)===['status'=>'REVIEW']);
}
$bad=$fixture;$bad['invoices'][0]['lines'][1]['ID']=$bad['invoices'][0]['lines'][0]['ID'];
checkCourseChangeEvidence($project($bad)===['status'=>'REVIEW']);
echo "PASS UC071 canonical FULL document projection and strict line identity\n";
