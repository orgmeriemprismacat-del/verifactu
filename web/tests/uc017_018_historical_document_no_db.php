<?php
declare(strict_types=1);
// No DB, session, mail or network. Run separately against WEB and PAY:
// php web/tests/uc017_018_historical_document_no_db.php web
// php web/tests/uc017_018_historical_document_no_db.php pay
$target = $argv[1] ?? '';
if (!in_array($target, ['web', 'pay'], true)) {
    throw new InvalidArgumentException('Choose web or pay');
}
$root = dirname(__DIR__, 2);
$app = $target === 'web' ? $root . '/web/app' : $root . '/sif/private/checkout-release';
require_once $app . '/inc/Uc087EnrollmentDocumentInput.php';
require_once $app . '/inc/Uc107MysqliEnrollmentMutexStore.php';
$count = 0;
function check(bool $ok, string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException($label);
    ++$count;
}
function rejects(callable $fn, string $message, ?int $code = null): void {
    try { $fn(); }
    catch (InvalidArgumentException | RuntimeException $e) {
        check($e->getMessage() === $message && ($code === null || $e->getCode() === $code), $message);
        return;
    }
    throw new RuntimeException('Unexpected acceptance: ' . $message);
}
// Historical spelling is not classified or rewritten by the input boundary.
foreach (['12345678Z', 'X1234567L', 'ab/12', 'AB', '  old-01  ', str_repeat('A', 30)] as $raw) {
    $request = ['dni' => $raw];
    check(Uc087EnrollmentDocumentInput::isLegacyReplayRequest($request), 'missing keys');
    check(Uc087EnrollmentDocumentInput::fromRequest($request) === null, 'legacy classification remains unknown');
    check($request['dni'] === $raw, 'original payload');
    rejects(fn() => Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment(null), 'UC087_DOCUMENT_FIELDS_REQUIRED', 422);
}
foreach (['', '  ', str_repeat('A', 31), "A\nB", 'é123', ['AB']] as $raw) {
    rejects(fn() => Uc087EnrollmentDocumentInput::fromRequest(['dni' => $raw]), 'UC087_LEGACY_DOCUMENT_INVALID');
}
foreach ([
    ['tipus_document' => null],
    ['pais_emissor_document' => null],
    ['tipus_document' => 'DNI'],
    ['pais_emissor_document' => 'ES'],
] as $partial) {
    $request = ['dni' => '12345678Z'] + $partial;
    check(!Uc087EnrollmentDocumentInput::isLegacyReplayRequest($request), 'partial metadata cannot downgrade');
    rejects(fn() => Uc087EnrollmentDocumentInput::fromRequest($request), 'UC087_DOCUMENT_FIELDS_REQUIRED');
}
foreach ([
    ['DNI', 'ES', '12345678Z', '12345678Z'],
    ['NIE', 'ES', 'X1234567L', 'X1234567L'],
    ['PASSAPORT', 'FR', 'ab/12', 'AB/12'],
    ['DOC_ID_ESTRANGER', 'DE', 'AB-12', 'AB-12'],
    ['ALTRE_ACREDITATIU', 'PT', 'AB 12', 'AB 12'],
] as [$type, $issuer, $raw, $number]) {
    $declared = Uc087EnrollmentDocumentInput::fromRequest(['dni' => $raw, 'tipus_document' => $type, 'pais_emissor_document' => $issuer]);
    check($declared === ['type' => $type, 'country' => $issuer, 'number' => $number], 'typed document');
    Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($declared);
    // Duplicate guard: unknown historic metadata does not authorize a new identity.
    Uc107MysqliEnrollmentMutexStore::assertDocumentCompatible($declared, null, null);
    check(true, 'legacy duplicate classification accepted by guard');
    Uc107MysqliEnrollmentMutexStore::assertDocumentCompatible($declared, $type, $issuer);
    check(true, 'same typed classification');
    foreach ([[$type, null], [null, $issuer], ['', ''], [$type, 'ZZ'], ['UNKNOWN', $issuer]] as [$storedType, $storedIssuer]) {
        rejects(fn() => Uc107MysqliEnrollmentMutexStore::assertDocumentCompatible($declared, $storedType, $storedIssuer), 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION');
    }
}
// Static integration boundaries, not a transaction or HTTP proof.
$buy = file_get_contents($app . '/RegalCurs.php');
$redeem = file_get_contents(($target === 'web' ? $root . '/web/public' : $app) . '/ajax/enviarInscripcioBescanvia.php');
foreach ([
    [$buy, '$existingDocumentType === $buyerType'],
    [$buy, '$existingDocumentIssuer === $buyerIssuer'],
    [$buy, 'UC087_DOCUMENT_FIELDS_REQUIRED'],
    [$redeem, '$storedDocumentType !== $studentDocumentType'],
    [$redeem, '$storedDocumentIssuer !== $studentDocumentIssuer'],
    [$redeem, 'Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($giftDocument)'],
] as [$source, $needle]) {
    check(is_string($source) && str_contains($source, $needle), 'source boundary: ' . $needle);
}
echo "$target: $count checks passed (pure PHP + source checks; no DB/HTTP)\n";
