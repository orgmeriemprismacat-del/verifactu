<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Service\RedsysCourseSignedDenialEvidence;

function check(bool $condition, string $description): void
{
    if (!$condition) {
        throw new RuntimeException($description);
    }
}
function rejects(callable $check, string $description): void
{
    try {
        $check();
    } catch (\Prisma\Sif\Exception\SifException $exception) {
        return;
    }
    throw new RuntimeException('Unsafe signed bank evidence accepted: ' . $description);
}

$parameters = 'opaque-base64-of-verified-signed-bank-parameters';
$digest = hash('sha256', $parameters);
$intent = [
    'UUID_INTENT' => '11111111-1111-4111-8111-111111111111',
    'DS_ORDER' => '123456789012',
    'IDPAG' => 34,
    'SOURCE_TYPE' => 'CURS',
    'SOURCE_ID' => '16',
    'STATUS' => 'PENDING',
    'EXPECTED_AMOUNT' => '90.00',
    'CURRENCY' => 'EUR',
    'TERMINAL' => '1',
];
$notification = [
    'DS_ORDER' => $intent['DS_ORDER'],
    'IDPAG' => '34',
    'IMPORT' => '90.00',
    'CURRENCY_CODE' => '978',
    'TERMINAL' => '1',
    'RESPONSE_CODE' => '9754',
    'STATUS' => 'ERROR',
    'SIGNATURE_VALID' => '1',
    'SIGNATURE_VERSION' => 'HMAC_SHA512_V2',
    'PAYLOAD_HASH' => $digest,
];
$signed = [
    'schema' => 'REDSYS_SIGNED_CALLBACK/1',
    'ds_order' => $intent['DS_ORDER'],
    'amount' => '90.00',
    'response_code' => '9754',
    'currency' => 'EUR',
    'terminal' => '1',
    'merchant_code' => '999000001',
    'signature_version' => 'HMAC_SHA512_V2',
    'merchant_parameters' => $parameters,
    'received_signature' => 'opaque-previously-verified-by-ingress',
    'signed_parameters_sha256' => $digest,
];
$journal = [
    'PAYLOAD_HASH' => $digest,
    'IMPORT' => '90.00',
    'RESPONSE_CODE' => '9754',
    'SIGNATURE_VERSION' => 'HMAC_SHA512_V2',
    'SIGNED_PAYLOAD_JSON' => json_encode($signed, JSON_THROW_ON_ERROR),
    'STATUS' => 'CAPTURED',
];
check(RedsysCourseSignedDenialEvidence::verifyRows($intent, $notification, $journal) === $digest,
    'Verified signed 9754 must qualify as final non-payment');
check(RedsysCourseSignedDenialEvidence::reference($intent['DS_ORDER']) ===
    'REDSYS_SIGNED_KO:123456789012', 'Proof reference must remain stable');

$authorized = static function (string $response, string $status) use ($intent, $notification, $journal, $signed): array {
    return [
        $intent,
        array_replace($notification, ['STATUS' => $status, 'RESPONSE_CODE' => $response]),
        array_replace($journal, [
            'RESPONSE_CODE' => $response,
            'SIGNED_PAYLOAD_JSON' => json_encode(
                array_replace($signed, ['response_code' => $response]), JSON_THROW_ON_ERROR
            ),
        ]),
    ];
};
$cases = [
    'unauthenticated notification' => [$intent, array_replace($notification, ['SIGNATURE_VALID' => '0']), $journal],
    'authorized payment (coherent)' => $authorized('0000', 'VALIDATED'),
    'authorized annulment (coherent)' => $authorized('0400', 'ERROR'),
    'authorized refund (coherent)' => $authorized('0900', 'ERROR'),
    'completed information operation' => $authorized('0300', 'ERROR'),
    'delayed annulment 0481' => $authorized('0481', 'ERROR'),
    '3DS V2.1 still authenticating' => $authorized('8210', 'ERROR'),
    '3DS V2.2 still authenticating' => $authorized('8220', 'ERROR'),
    'bank processing another card operation' => $authorized('9997', 'ERROR'),
    'bank requesting card data' => $authorized('9998', 'ERROR'),
    'bank redirecting to issuer authentication' => $authorized('9999', 'ERROR'),
    'unspecified bank technical result' => $authorized('0909', 'ERROR'),
    'mismatched amount' => [$intent, array_replace($notification, ['IMPORT'=>'91.00']), $journal],
    'mismatched IDPAG' => [$intent, array_replace($notification, ['IDPAG'=>'35']), $journal],
    'mismatched terminal' => [$intent, array_replace($notification, ['TERMINAL'=>'2']), $journal],
    'foreign bank order' => [$intent, array_replace($notification, ['DS_ORDER'=>'123456789013']), $journal],
    'signed hash differs' => [$intent, array_replace($notification, ['PAYLOAD_HASH'=>str_repeat('f',64)]), $journal],
    'signed journal quarantined' => [$intent, $notification, array_replace($journal, ['STATUS'=>'REVIEW_REQUIRED'])],
    'signed json altered' => [$intent, $notification, array_replace($journal, ['SIGNED_PAYLOAD_JSON'=>'{}'])],
    'signed merchant parameters corrupted' => [$intent, $notification, array_replace($journal, [
        'SIGNED_PAYLOAD_JSON'=>json_encode(array_replace($signed, ['merchant_parameters'=>'corrupt']), JSON_THROW_ON_ERROR)
    ])],
    'wrong product owner' => [array_replace($intent, ['SOURCE_TYPE'=>'GRUP']), $notification, $journal],
    'bank intent in review' => [array_replace($intent, ['STATUS'=>'REVIEW']), $notification, $journal],
    'wrong price snapshot' => [array_replace($intent, ['EXPECTED_AMOUNT'=>'100.00']), $notification, $journal],
];
foreach ($cases as $name => [$candidate, $receipt, $evidence]) {
    rejects(fn() => RedsysCourseSignedDenialEvidence::verifyRows(
        $candidate, $receipt, $evidence
    ), $name);
}

// Rechecking a cancelled, already proven KO must still match signed custody.
check(RedsysCourseSignedDenialEvidence::verifyRows(
    array_replace($intent, ['STATUS'=>'CANCELLED']), $notification, $journal
) === $digest, 'Previously retired signed KO must remain independently verifiable');
[$declinedIntent, $declinedNotification, $declinedJournal] = $authorized('0190', 'ERROR');
check(RedsysCourseSignedDenialEvidence::verifyRows(
    $declinedIntent, $declinedNotification, $declinedJournal
) === $digest, 'A signed, definitive issuer denial 0190 is also eligible');

echo 'UC-014 signed KO proof: 3 valid + ' . count($cases) . ' negative pure fixtures OK' . PHP_EOL;
