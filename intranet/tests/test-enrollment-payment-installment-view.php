<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetEnrollmentPaymentReader.php';
require_once dirname(__DIR__) . '/app/IntranetStudentPersonalEditor.php';
$check = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
};
foreach ([[0,'No'],['0','No'],[1,'Sí'],['1','Sí'],[null,'No consta'],['','No consta'],[2,'Valor històric no vàlid: 2']] as [$input,$expected]) {
    $check(IntranetEnrollmentPaymentReader::installmentPreference($input) === $expected, 'Exact preference');
}
$row = [
    'A_PAGAR'=>'90.00', 'PAGAMENT'=>'30.00', 'DATA_PAG'=>null, 'IDPAG'=>'1234',
    'PAG_OBSERVACIONS'=>'Nota', 'FRACCIONAT'=>'1', 'FRACCIO'=>"(30 € 10/12/2026)\n<test>",
    'FACTURA_RELACIONADA'=>null, 'DATA_RECLAMACIO'=>null, 'RECLAMAT'=>'', 'TIPUS_INSC'=>'I',
];
$evidence = ['matched'=>['TPV'], 'review'=>[]];
$html = IntranetEnrollmentPaymentReader::render($row,$evidence,42);
$check(str_contains($html,'COM HA FRACCIONAT (HISTÒRIC)'), 'Original history retained');
$check(str_contains($html,'(30 € 10/12/2026)' . "\n" . '&lt;test&gt;'), 'History escaped and multiline preserved');
$check(!str_contains($html,'<test>'), 'No raw markup');
$check(str_contains($html,'prisma-payment-field-fraccionat') && str_contains($html,'>Sí</p>'), 'Preference visible');
$check(str_contains($html,'prisma-edit-payment'), 'Notes edit visible when no review');
$review = IntranetEnrollmentPaymentReader::render($row,['matched'=>[], 'review'=>['TPV']],42);
$check(!str_contains($review,'prisma-edit-payment'), 'Review blocks administrative edit');
foreach (['fraccionat','fraccio'] as $key) {
    $check(!array_key_exists($key,IntranetStudentPersonalEditor::fields('payment')), 'Payment history and preference protected');
}
$row['FRACCIONAT'] = null;
$check(str_contains(IntranetEnrollmentPaymentReader::render($row,$evidence,42),'>No consta</p>'), 'Unknown not interpreted as no');
echo "ENROLLMENT_PAYMENT_INSTALLMENT_VIEW: PASS (pure render, no DB)\n";
