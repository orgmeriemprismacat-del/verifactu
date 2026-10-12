<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/apiRedsys.php';
require_once __DIR__ . '/../inc/TallerLegacyAmountGuard.php';
require_once __DIR__ . '/../inc/TallerLegacyCallbackVerifier.php';

function expectRejected(callable $action, string $case): void
{
    try {
        $action();
    } catch (RuntimeException $exception) {
        return;
    }
    throw new RuntimeException('TALLER test unexpectedly accepted: ' . $case);
}

if (TallerLegacyAmountGuard::cents('12,30') !== 1230
    || TallerLegacyAmountGuard::cents('12.3') !== 1230
    || TallerLegacyAmountGuard::euros(1230) !== '12.30') {
    throw new RuntimeException('TALLER cent conversion failed');
}
foreach (['-1', '12.345', '1e5', 'NaN', '<script>', ''] as $invalid) {
    expectRejected(static fn() => TallerLegacyAmountGuard::cents($invalid), 'invalid money ' . $invalid);
}

// A test-only generated key: NEVER a merchant credential.
$key = base64_encode(str_repeat('T', 24));
$parameters = base64_encode((string) json_encode([
    'Ds_Order' => '1234567890',
    'Ds_Amount' => '1230',
    'Ds_Response' => '0000',
], JSON_THROW_ON_ERROR));
$api = new RedsysAPI();
$signature = $api->createMerchantSignatureNotif($key, $parameters);
$post = [
    'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
    'Ds_MerchantParameters' => $parameters,
    'Ds_Signature' => $signature,
];
$query = ['order' => '1234567890', 'import' => '12.30', 'idPag' => '123'];
$verified = TallerLegacyCallbackVerifier::verify($post, $query, $key);
if ($verified['amount_cents'] !== 1230 || $verified['order'] !== '1234567890') {
    throw new RuntimeException('TALLER signed callback failed');
}
expectRejected(static fn() => TallerLegacyCallbackVerifier::verify(
    array_replace($post, ['Ds_Signature' => str_repeat('A', strlen($signature))]),
    $query,
    $key
), 'signature tampering');
expectRejected(static fn() => TallerLegacyCallbackVerifier::verify(
    $post,
    array_replace($query, ['order' => '1234567891']),
    $key
), 'order tampering');
expectRejected(static fn() => TallerLegacyCallbackVerifier::verify(
    $post,
    array_replace($query, ['import' => '12.31']),
    $key
), 'amount tampering');
expectRejected(static fn() => TallerLegacyCallbackVerifier::verify(
    array_replace($post, ['Ds_SignatureVersion' => 'HMAC_SHA512_V2']),
    $query,
    $key
), 'version mismatch');
echo "TALLER pure security guards: PASS (NOT SIF / NOT E2E)\n";
