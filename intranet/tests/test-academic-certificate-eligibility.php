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
$check(IntranetAcademicCertificateService::availableMode($row) === 'FINAL', 'all courses final');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['futur'=>true,'acabat'=>false,'inscrit'=>'0','certificat'=>''])) === 'INSCRIT', 'all courses upcoming');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['actiu'=>true,'acabat'=>false,'certificat'=>''])) === 'INSCRIT', 'all courses active');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['actiu'=>true])) === 'FINAL', 'last day with approved result');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['actiu'=>true,'certificat'=>''])) === 'INSCRIT', 'last day without academic result');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['certificat'=>''])) === null, 'finished without academic result disabled');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['pagament'=>null])) === null, 'unknown payment disabled');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['inscrit'=>'C'])) === null, 'changed enrollment disabled');
$check(IntranetAcademicCertificateService::availableMode(array_replace($row, ['edition'=>'JORNADA','estat'=>'1'])) === 'FINAL', 'real jornada result');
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
$day = new DateTimeImmutable('2026-11-20', new DateTimeZone('Europe/Madrid'));
$check(IntranetAcademicCertificateService::appendJournal(null, 'DIGITAL', $day) ===
    '20/11/2026 (D)', 'fresh academic download journal with null origin');
$check(IntranetAcademicCertificateService::appendJournal('', 'PAPER', $day) ===
    '20/11/2026 (P)', 'fresh paper journal with empty legacy origin');
$check(IntranetAcademicCertificateService::appendJournal('19/11/2026 (D)', 'APROFITAMENT', $day) ===
    '19/11/2026 (D) - 20/11/2026 (A)', 'append without losing original audit');
$check(IntranetAcademicCertificateService::appendJournal(' 19/11/2026 (D) ', 'INSCRIT', $day) ===
    ' 19/11/2026 (D)  - 20/11/2026 (I)', 'preserve legacy note bytes before appending');
$check(mb_strlen(IntranetAcademicCertificateService::appendJournal(
    str_repeat('x', 133), 'PAPER', $day
), 'UTF-8') === 150, 'allow exactly max 150 characters from the WEB schema');
try {
    IntranetAcademicCertificateService::appendJournal(str_repeat('x', 134), 'PAPER', $day);
    throw new Exception('accepted too-long audit');
} catch (RuntimeException $error) {
    $check($error->getCode() === 409, 'block overflow rather than silently truncating varchar(150)');
}
try {
    IntranetAcademicCertificateService::appendJournal(null, 'SOBRE', $day);
    throw new Exception('envelope entered journal');
} catch (RuntimeException $error) {
    $check($error->getCode() === 422, 'no OBS CERT journal for envelope');
}
$check(!IntranetAcademicCertificateService::eligible(array_replace($row,['apagar'=>null]), 'PAPER'), 'unknown amount is not zero');
$check(IntranetAcademicCertificateService::sameCertificateContext($row + ['observacio_certificat'=>'old'], $row + ['observacio_certificat'=>'new']), 'concurrent journal append does not invalidate identity');
$check(!IntranetAcademicCertificateService::sameCertificateContext($row, array_replace($row,['dni'=>'12345678Z'])), 'changed identity invalidates rendered certificate');
$check(!IntranetAcademicCertificateService::sameCertificateContext($row, array_replace($row,['certificat'=>'NO APROVAT'])), 'changed certificate result invalidates rendered certificate');
echo 'ACADEMIC CERTIFICATE PURE: ' . $checks . ' PASS / 0 FAIL (no BD, PDF, hosting)' . PHP_EOL;
