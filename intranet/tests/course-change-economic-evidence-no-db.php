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
foreach (['A', 'R', 'B', 'OTHER'] as $key) {
    $fixture['invoices'][] = [
        'invoice' => ['uuid_factura' => $key, 'num_visible' => $key, 'tipus_factura' => $key === 'R' ? 'R1' : 'F1',
            'is_historical' => $key === 'A', 'totals' => ['total' => $key === 'R' ? '-5.00' : '100.00']],
        'lines' => $key === 'R' ? [] : [['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => $key === 'OTHER' ? 8 : 7]],
    ];
}
$project = static fn(array $data): array => IntranetCourseChangeEconomicEvidence::project($data, 7, 'TEST');
$result = $project($fixture);
$rows = array_column($result['rows'], null, 'number');
checkCourseChangeEvidence(count($rows) === 3 && isset($rows['B']) && !isset($rows['OTHER']));
checkCourseChangeEvidence($result['incomplete'] && $rows['A']['historical'] && $rows['R']['corrects'] === ['A']);
checkCourseChangeEvidence($rows['A']['allocations'] === [['type' => 'CHARGE', 'amount' => '10.00']]);
foreach ([['projection' => 'MINIMAL'], ['person' => ['anchor_enrollment_id' => 8]],
    ['enrollments' => [['ID' => 7, 'DNI' => 'OTHER']]], ['invoices' => []], ['read_only' => false]] as $override) {
    checkCourseChangeEvidence($project($override + $fixture) === ['status' => 'REVIEW']);
}
