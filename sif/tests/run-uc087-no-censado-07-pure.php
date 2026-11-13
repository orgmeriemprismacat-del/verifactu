<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary as Recipient;
use Prisma\Sif\Service\FiscalRecipientNonCensado07Correction as Correction;
use Prisma\Sif\Service\FiscalRecordUc074ApiRequest;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

$passes = 0;
function nc07Pass(string $label, bool $ok): void
{
    global $passes;
    if (!$ok) throw new RuntimeException('FAIL no-censado-07: ' . $label);
    $passes++;
    echo 'PASS no-censado-07: ' . $label . PHP_EOL;
}
function nc07Reject(string $label, callable $call, int $expected = 422): void
{
    try {
        $call();
    } catch (SifException $error) {
        nc07Pass($label, $error->getCode() === $expected);
        return;
    }
    throw new RuntimeException('FAIL no-censado-07 accepted: ' . $label);
}

$expectedId = ['IDOtro' => ['CodigoPais' => 'ES', 'IDType' => '07', 'ID' => '12345678Z']];
nc07Pass('Spanish 07 XML identity', Recipient::toAeatNonCensado07Identifier('12345678Z') === $expectedId);
nc07Reject('incorrect mathematical NIF', static fn () => Recipient::toAeatNonCensado07Identifier('12345678A'));
nc07Reject('unknown mathematical family fails closed', static fn () => Recipient::toAeatNonCensado07Identifier('K1234567A'));
nc07Reject('noncanonical lower-case NIF', static fn () => Recipient::toAeatNonCensado07Identifier('12345678z'));

$oldFlag = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
try {
    putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1');
    $checkout = ['country' => 'ES', 'nif' => '12345678Z', 'id_type' => '07', 'id_country' => 'ES'];
    nc07Reject('ordinary checkout cannot force 07 even with foreign IDOtro enabled',
        static fn () => Recipient::normalizeForCheckout($checkout));
    nc07Reject('ordinary fiscal mapper still rejects checkout-supplied 07',
        static fn () => Recipient::toAeatIdentifier($checkout));
} finally {
    putenv($oldFlag === false ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
        : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $oldFlag);
}

$business = [
    'reason' => Correction::REASON,
    'subsanation_kind' => 'SIN_REGISTRO_PREVIO',
    'reference' => 'CASE-07-TEST-001',
    'recipient_identity_review' => 'NIF_AND_NAME_CONFIRMED',
    'census_review_result' => 'NOT_CENSUSED_CONFIRMED',
    'census_review_reference' => 'HUMAN-CENSUS-REVIEW-001',
    'census_review_date' => '2026-11-13',
];
$api = new FiscalRecordUc074ApiRequest();
$request = [
    'action' => 'preview_record',
    'uuid_factura' => '123e4567-e89b-42d3-a456-426614174000',
    'record_type' => 'SUBSANACIO',
    'input' => $business,
];
nc07Pass('signed UC074 preview accepts explicitly reviewed exception',
    $api->parse($request)['input'] === $business);

foreach ([
    'no recipient review' => ['recipient_identity_review' => null],
    'unconfirmed name' => ['recipient_identity_review' => 'NIF_ONLY'],
    'unconfirmed census' => ['census_review_result' => 'UNKNOWN'],
    'no census reference' => ['census_review_reference' => ''],
    'bad review date' => ['census_review_date' => '2026-02-31'],
    'missing review date' => ['census_review_date' => null],
] as $label => $changes) {
    $candidate = $business;
    foreach ($changes as $key => $value) {
        if ($value === null) unset($candidate[$key]);
        else $candidate[$key] = $value;
    }
    nc07Reject($label, static fn () => $api->parse(array_replace($request, ['input' => $candidate])));
}
$badMode = $business;
$badMode['subsanation_kind'] = 'SUBSANACION';
nc07Reject('07 cannot claim an existing accepted AEAT registration',
    static fn () => $api->parse(array_replace($request, ['input' => $badMode])));
$unrelated = [
    'reason' => 'OTHER_CORRECTION', 'subsanation_kind' => 'SIN_REGISTRO_PREVIO',
    'reference' => 'CASE-OTHER', 'census_review_result' => 'NOT_CENSUSED_CONFIRMED',
];
nc07Reject('other reasons cannot smuggle census fields',
    static fn () => $api->parse(array_replace($request, ['input' => $unrelated])));

$fields = [
    'TipoFactura' => 'F1',
    'Destinatarios' => ['IDDestinatario' => [[
        'NombreRazon' => 'Client Exemple',
        'NIF' => '12345678Z',
    ]]],
    'CuotaTotal' => '0.00',
    'ImporteTotal' => '100.00',
];
$frozenBilling = ['name' => 'Client Exemple', 'nif' => '12345678Z'];
$response = [
    'estado_registro' => 'Incorrecto', 'error_code' => '1239',
    'error_message' => 'Error en el bloque Destinatario', 'duplicate' => false,
];
$proof = [
    'status' => 'REJECTED', 'queue_status' => 'DEAD_LETTER', 'duplicate' => false,
    'response_json_sha256' => (new PayloadIdempotencyValidator())->calculateHash($response),
];
$state = ['remote_presence' => 'ABSENT', 'latest_terminal' => $proof];
$previous = [
    'ESTAT_AEAT' => 'REJECTED', 'QUEUE_STATUS' => 'DEAD_LETTER',
    'AEAT_RESPONSE_JSON' => json_encode($response, JSON_THROW_ON_ERROR),
];
$before = $fields;
$corrected = Correction::apply($fields, $frozenBilling, $previous, $state, $business);
nc07Pass('new record changes only the recipient identification',
    $corrected['Destinatarios']['IDDestinatario'][0] === [
        'NombreRazon' => 'Client Exemple', ...$expectedId,
    ] && $corrected['TipoFactura'] === 'F1' && $corrected['ImporteTotal'] === '100.00');
nc07Pass('the original AEAT fields and response remain untouched',
    $fields === $before && $previous['ESTAT_AEAT'] === 'REJECTED');

$wrongError = $previous;
$wrongResponse = $response;
$wrongResponse['error_code'] = '9999';
$wrongError['AEAT_RESPONSE_JSON'] = json_encode($wrongResponse, JSON_THROW_ON_ERROR);
nc07Reject('generic recipient error is not enough', static fn () =>
    Correction::apply($fields, $frozenBilling, $wrongError, $state, $business), 409);
$missingEvidence = $business;
$missingEvidence['recipient_identity_review'] = 'NOT_CHECKED';
nc07Reject('1239 cannot infer that name and NIF were reviewed', static fn () =>
    Correction::apply($fields, $frozenBilling, $previous, $state, $missingEvidence));
$acceptedState = $state;
$acceptedState['remote_presence'] = 'EXISTS';
nc07Reject('accepted with errors is not an absent rejected alta', static fn () =>
    Correction::apply($fields, $frozenBilling, $previous, $acceptedState, $business), 409);
$tampered = $state;
$tampered['latest_terminal']['response_json_sha256'] = str_repeat('f', 64);
nc07Reject('wrong terminal response fingerprint', static fn () =>
    Correction::apply($fields, $frozenBilling, $previous, $tampered, $business), 409);
$wrongName = $frozenBilling;
$wrongName['name'] = 'Nom Diferent';
nc07Reject('identity mismatch requires human correction, not 07', static fn () =>
    Correction::apply($fields, $wrongName, $previous, $state, $business), 409);
$multi = $fields;
$multi['Destinatarios']['IDDestinatario'][] = $multi['Destinatarios']['IDDestinatario'][0];
nc07Reject('no silent multi-recipient mutation', static fn () =>
    Correction::apply($multi, $frozenBilling, $previous, $state, $business), 409);
nc07Reject('not available for F2 without explicit recipient', static fn () =>
    Correction::apply(array_replace($fields, ['TipoFactura' => 'F2']), $frozenBilling,
        $previous, $state, $business), 409);

echo "UC087 no-censado-07 no-DB: {$passes} PASS" . PHP_EOL;
