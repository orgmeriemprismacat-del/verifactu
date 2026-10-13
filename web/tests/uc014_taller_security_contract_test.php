<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/apiRedsys.php';
require_once __DIR__ . '/../inc/TallerLegacyAmountGuard.php';
require_once __DIR__ . '/../inc/TallerLegacyCallbackVerifier.php';
require_once __DIR__ . '/../inc/TallerLegacyReviewInbox.php';

function tallerExpectRejected(callable $action, string $case): void
{
    try {
        $action();
    } catch (RuntimeException $exception) {
        return;
    }
    throw new RuntimeException('TALLER unexpected acceptance: ' . $case);
}
function tallerAssert(bool $condition, string $case): void
{
    if (!$condition) {
        throw new RuntimeException('TALLER test failed: ' . $case);
    }
}

tallerAssert(TallerLegacyAmountGuard::cents('12,30') === 1230, 'comma cents');
tallerAssert(TallerLegacyAmountGuard::cents('12.3') === 1230, 'short decimals');
tallerAssert(TallerLegacyAmountGuard::euros(1230) === '12.30', 'euros');
foreach (['-1', '12.345', '1e5', 'NaN', '<script>', ''] as $invalid) {
    tallerExpectRejected(
        static fn() => TallerLegacyAmountGuard::cents($invalid),
        'invalid money ' . $invalid
    );
}

// Synthetic key and merchant identifiers are test fixtures, NOT credentials.
$key = base64_encode(str_repeat('T', 24));
$merchant = '123456789';
$terminal = '1';
$fields = [
    'Ds_Order' => '1234567890',
    'Ds_Amount' => '1230',
    'Ds_Response' => '0000',
    'Ds_MerchantCode' => $merchant,
    'Ds_Terminal' => $terminal,
    'Ds_Currency' => '978',
];
$makePost = static function (array $payload) use ($key): array {
    $params = base64_encode((string) json_encode($payload, JSON_THROW_ON_ERROR));
    $api = new RedsysAPI();
    return [
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        'Ds_MerchantParameters' => $params,
        'Ds_Signature' => $api->createMerchantSignatureNotif($key, $params),
    ];
};
$post = $makePost($fields);
$query = ['order' => $fields['Ds_Order'], 'import' => '12.30', 'idPag' => '123', 'dni' => 'DO-NOT-STORE'];
$verify = static fn(array $payload, array $url) =>
    TallerLegacyCallbackVerifier::verify($payload, $url, $key, $merchant, $terminal);

$verified = $verify($post, $query);
tallerAssert($verified['amount_cents'] === 1230, 'signed amount');
tallerAssert($verified['response_code'] === '0000', 'signed response');
tallerAssert($verified['merchant_code'] === $merchant, 'merchant');
tallerAssert($verified['terminal'] === $terminal, 'terminal');

tallerExpectRejected(static fn() => $verify(
    array_replace($post, ['Ds_Signature' => str_repeat('A', strlen($post['Ds_Signature']))]), $query
), 'bad signature');
$queryWrongOrder = $verify($post, array_replace($query, ['order' => '1234567891']));
tallerAssert(in_array('TALLER_REDSYS_QUERY_ORDER_MISMATCH', $queryWrongOrder['query_mismatches'], true),
    'signed payment with tampered URL order remains reviewable');
$queryWrongAmount = $verify($post, array_replace($query, ['import' => '12.31']));
tallerAssert(in_array('TALLER_REDSYS_AMOUNT_MISMATCH', $queryWrongAmount['query_mismatches'], true)
    && $queryWrongAmount['amount_cents'] === 1230,
    'signed bank amount is authoritative even when GET amount differs');
tallerExpectRejected(static fn() => $verify(
    array_replace($post, ['Ds_SignatureVersion' => 'HMAC_SHA512_V2']), $query
), 'wrong version');
foreach ([
    ['Ds_MerchantCode' => '999999999'],
    ['Ds_Terminal' => '2'],
    ['Ds_Currency' => '840'],
] as $mutation) {
    $tamperedSigned = $makePost(array_replace($fields, $mutation));
    tallerExpectRejected(static fn() => $verify($tamperedSigned, $query), 'wrong signed merchant/terminal/currency');
}

$previousReviewDir = getenv('SIF_TALLER_LEGACY_REVIEW_DIR');
putenv('SIF_TALLER_LEGACY_REVIEW_DIR=');
tallerExpectRejected(
    static fn() => TallerLegacyReviewInbox::store($verified, $query, $post),
    'unconfigured review storage must fail closed'
);

$originalDocroot = $_SERVER['DOCUMENT_ROOT'] ?? null;
$directory = sys_get_temp_dir() . '/prisma-taller-review-test-' . bin2hex(random_bytes(5));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Unable to create test review folder');
}
try {
    $_SERVER['DOCUMENT_ROOT'] = $directory;
    putenv('SIF_TALLER_LEGACY_REVIEW_DIR=' . $directory);
    tallerExpectRejected(
        static fn() => TallerLegacyReviewInbox::store($verified, $query, $post),
        'review dir in document root'
    );
    $_SERVER['DOCUMENT_ROOT'] = '/var/empty/taller-test-document-root';
    chmod($directory, 0755);
    tallerExpectRejected(
        static fn() => TallerLegacyReviewInbox::store($verified, $query, $post),
        'review directory must not be world readable'
    );
    chmod($directory, 0700);
    $stored = TallerLegacyReviewInbox::store($verified, $query, $post);
    tallerAssert($stored['stored'] === true, 'first receipt archived');
    $replayed = TallerLegacyReviewInbox::store($verified, $query, $post);
    tallerAssert($replayed['stored'] === false, 'duplicate receipt idempotent');
    $files = glob($directory . '/*.json');
    tallerAssert(is_array($files) && count($files) === 1, 'one immutable receipt');
    $evidence = file_get_contents($files[0]);
    tallerAssert(is_string($evidence), 'read evidence');
    $saved = json_decode($evidence, true);
    tallerAssert($saved['status'] === 'REVIEW_REQUIRED', 'review-only state');
    tallerAssert($saved['auto_ledger_write'] === false, 'no automatic ledger update');
    tallerAssert($saved['untrusted_query_idpag_claim'] === '123', 'claim kept as untrusted');
    tallerAssert($saved['legacy_query_mismatches'] === [], 'untampered signed receipt');
    tallerAssert($queryWrongAmount['amount_euros'] === '12.30', 'no browser money used');
    tallerAssert(!str_contains($evidence, 'DO-NOT-STORE'), 'PII not archived');
    tallerAssert(!str_contains($evidence, $post['Ds_MerchantParameters']), 'raw signed payload not archived');

    // A different signed notification for the same order gets its own custody.
    $post2 = $makePost(array_replace($fields, ['Ds_Response' => '0190']));
    $verified2 = $verify($post2, $query);
    $newRecord = TallerLegacyReviewInbox::store($verified2, $query, $post2);
    tallerAssert($newRecord['stored'] === true, 'different notification preserved');
    tallerAssert(count(glob($directory . '/*.json')) === 2, 'distinct receipts preserved');
} finally {
    if ($previousReviewDir === false) {
        putenv('SIF_TALLER_LEGACY_REVIEW_DIR');
    } else {
        putenv('SIF_TALLER_LEGACY_REVIEW_DIR=' . $previousReviewDir);
    }
    if ($originalDocroot === null) {
        unset($_SERVER['DOCUMENT_ROOT']);
    } else {
        $_SERVER['DOCUMENT_ROOT'] = $originalDocroot;
    }
    foreach (glob($directory . '/*.json') ?: [] as $path) {
        unlink($path);
    }
    rmdir($directory);
}

echo "TALLER V1 secure REVIEW inbox: PASS (no DB or SIF E2E)\n";
