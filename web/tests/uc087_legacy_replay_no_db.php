<?php
declare(strict_types=1);
// PREPARED, NOT EXECUTED: no mysqli/HTTP/SMTP. Exercises the real input
// boundary and real PACK fingerprint functions, not a new replay protocol.
require_once dirname(__DIR__) . '/inc/Uc087EnrollmentDocumentInput.php';

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
$legacy = [
    'nom' => ' Ada ', 'cog' => 'Legacy', 'dni' => ' ab-1234 ',
    'email' => 'ada@example.invalid', 'comentaris' => "line one\r\nline two",
    'requestId' => '12345678-1234-4123-8123-123456789abc',
];
$original = $legacy;
$check(Uc087EnrollmentDocumentInput::isLegacyReplayRequest($legacy), 'both absent fields select recovery-only mode');
$check(Uc087EnrollmentDocumentInput::fromRequest($legacy) === null, 'legacy request does not invent classification');
$check($legacy === $original, 'legacy payload bytes and case are unchanged for original capability');
try {
    Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment(null);
    throw new RuntimeException('FAIL legacy input authorized a new enrollment');
} catch (InvalidArgumentException $error) {
    $check($error->getMessage() === 'UC087_DOCUMENT_FIELDS_REQUIRED' && $error->getCode() === 422,
        'no proven original replay means 422 before a new claim');
}

$typed = $legacy + ['tipus_document' => 'PASSAPORT', 'pais_emissor_document' => 'FR'];
$student = Uc087EnrollmentDocumentInput::fromRequest($typed);
$check($student === ['type' => 'PASSAPORT', 'country' => 'FR', 'number' => 'AB-1234'], 'typed input follows canonical validation');
Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($student);
$check(!Uc087EnrollmentDocumentInput::isLegacyReplayRequest($typed), 'typed input never selects old replay hash');

foreach ([
    $legacy + ['tipus_document' => null],
    $legacy + ['tipus_document' => ''],
    $legacy + ['pais_emissor_document' => null],
    $legacy + ['pais_emissor_document' => ''],
    $legacy + ['tipus_document' => 'PASSAPORT'],
    $legacy + ['pais_emissor_document' => 'FR'],
    $legacy + ['tipus_document' => null, 'pais_emissor_document' => null],
    $legacy + ['tipus_document' => 'PASSAPORT', 'pais_emissor_document' => 'XX'],
    array_replace($legacy, ['dni' => '']),
    array_replace($legacy, ['dni' => str_repeat('A', 31)]),
    array_replace($legacy, ['dni' => ['AB1234']]),
    array_replace($legacy, ['dni' => "AB\n1234"]),
    array_replace($legacy, ['dni' => 'ÀB1234']),
] as $index => $request) {
    try {
        Uc087EnrollmentDocumentInput::fromRequest($request);
        throw new RuntimeException('FAIL invalid or partial input accepted ' . $index);
    } catch (InvalidArgumentException $expected) {
        $check(true, 'invalid/partial input cannot downgrade to legacy ' . $index);
    }
}

// Load only the pure functions from the real route, without its includes,
// database setup, response handlers, journal or email implementations.
$source = file_get_contents(dirname(__DIR__) . '/ajax/enviarInscripcioPack.php');
$start = is_string($source) ? strpos($source, 'function uc015PackRequestPayload(') : false;
$end = is_string($source) ? strpos($source, 'function uc015PackConfirmationHash(') : false;
if (!is_int($start) || !is_int($end) || $end <= $start) {
    throw new RuntimeException('PACK pure fingerprint functions missing');
}
eval(substr($source, $start, $end - $start));
$legacyHash = uc015PackRequestHash($legacy);
$typedHash = uc015PackRequestHash($typed);
$check($legacyHash === 'af577000a770e38dbaaad605af5c1b52dc54c22010688b0be008c28e53894f5d',
    'original RH1 fixture stays byte-compatible without added keys');
$check($typedHash === '344252e41cb84eeb34bb1be0da4fda126e74b1f158c133193a2fb0a7c933b2af',
    'typed RH1 fixture preserves both new fields');
$check($typedHash !== $legacyHash, 'typed requests cannot recover using an old untyped fingerprint');
$typedChangedCountry = array_replace($typed, ['pais_emissor_document' => 'DE']);
$typedChangedType = array_replace($typed, ['tipus_document' => 'DOC_ID_ESTRANGER']);
$check(uc015PackRequestHash($typedChangedCountry) !== $typedHash, 'typed issuing-country change conflicts on replay');
$check(uc015PackRequestHash($typedChangedType) !== $typedHash, 'typed document-type change conflicts on replay');
$legacyPayload = uc015PackRequestPayload($legacy);
$check(!array_key_exists('tipus_document', $legacyPayload)
    && !array_key_exists('pais_emissor_document', $legacyPayload), 'old RH1 has no synthesized empty keys');
$partial = uc015PackRequestPayload($legacy + ['tipus_document' => '']);
$check(array_key_exists('tipus_document', $partial)
    && array_key_exists('pais_emissor_document', $partial), 'partial typed hash never falls back even though validation rejects it');
echo "UC087 legacy replay input/fingerprint fixtures: {$checks} PASS; no database/HTTP/SMTP.\n";
