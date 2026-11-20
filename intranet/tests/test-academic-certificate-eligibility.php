<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetAcademicCertificateService.php';

$checks = 0;
$check = static function (bool $ok, string $name) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    ++$checks;
};

$row = [
    'dni' => '00000000T', 'inscrit' => '1', 'certificat' => 'APTE',
    'generat' => 0, 'apagar' => 100.00, 'pagament' => 100.00,
    'estat' => 'F', 'futur' => false, 'actiu' => false, 'acabat' => true,
];

$check(IntranetAcademicCertificateService::eligible($row, 'DIGITAL'), 'completed digital');
$check(IntranetAcademicCertificateService::eligible($row, 'PAPER'), 'completed paper');
$check(IntranetAcademicCertificateService::eligible($row, 'APROFITAMENT'), 'completed achievement');
$check(IntranetAcademicCertificateService::eligible($row, 'SOBRE'), 'completed envelope');
$check(!IntranetAcademicCertificateService::eligible($row, 'INSCRIT'), 'no active-enrollment letter after ending');
$check(!IntranetAcademicCertificateService::eligible($row + [], 'UNKNOWN'), 'unknown type denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['inscrit'=>'X']), 'DIGITAL'), 'cancelled denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['inscrit'=>'M']), 'DIGITAL'), 'delinquent denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['inscrit'=>'C']), 'DIGITAL'), 'changed course denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['certificat'=>'no aprovat']), 'PAPER'), 'not approved denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['certificat'=>'']), 'PAPER'), 'missing result denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['estat'=>'P']), 'PAPER'), 'course pending denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['acabat'=>false]), 'PAPER'), 'unfinished denied');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, ['apagar'=>120.00]), 'PAPER'), 'outstanding denied');
$check(IntranetAcademicCertificateService::eligible(array_replace($row, [
    'actiu'=>true, 'acabat'=>false, 'certificat'=>'',
]), 'INSCRIT'), 'active enrolled certificate');
$check(IntranetAcademicCertificateService::eligible(array_replace($row, [
    'futur'=>true, 'acabat'=>false, 'inscrit'=>'0', 'certificat'=>'',
]), 'INSCRIT'), 'pending enrolled certificate');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, [
    'actiu'=>true, 'acabat'=>false, 'apagar'=>100, 'pagament'=>0,
]), 'INSCRIT'), 'unpaid enrollment denied');
$check(IntranetAcademicCertificateService::eligible(array_replace($row, [
    'actiu'=>true, 'acabat'=>false, 'apagar'=>100, 'pagament'=>10,
]), 'INSCRIT'), 'partially paid active enrollment');
$check(!IntranetAcademicCertificateService::eligible(array_replace($row, [
    'actiu'=>true, 'acabat'=>false, 'inscrit'=>'X',
]), 'INSCRIT'), 'cancelled active enrollment denied');
$check(IntranetAcademicCertificateService::id('3000037') === 3000037, 'valid enrollment id');
foreach (['', '0', '-1', '1 OR 1=1', '../1', '2147483648'] as $invalid) {
    try { IntranetAcademicCertificateService::id($invalid); throw new Exception('accepted'); }
    catch (RuntimeException $e) { $check($e->getMessage() !== 'accepted', 'reject invalid enrollment id'); }
}
$check(IntranetAcademicCertificateService::type('SOBRE') === 'SOBRE', 'envelope type');
try {
    IntranetAcademicCertificateService::type('../../pay');
    throw new Exception('accepted');
} catch (RuntimeException $e) {
    $check($e->getMessage() !== 'accepted', 'reject invalid certificate type');
}
$check(IntranetAcademicCertificateService::filename(3000037, 'DIGITAL') === 'certificat-3000037-digital.pdf', 'generic no-PII filename');
echo 'ACADEMIC CERTIFICATE PURE: ' . $checks . ' PASS / 0 FAIL (no BD, PDF, hosting)' . PHP_EOL;
