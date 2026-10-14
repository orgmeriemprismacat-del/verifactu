<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/inc/apiRedsys.php';
require_once dirname(__DIR__) . '/inc/GroupLegacyCallbackVerifier.php';
require_once dirname(__DIR__) . '/inc/GroupLegacyReviewInbox.php';

function expect(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('TEST_FAILED: ' . $message);
}
function denied(callable $call, string $message): void {
    try { $call(); } catch (RuntimeException $e) { return; }
    throw new RuntimeException('EXPECTED_DENIAL: ' . $message);
}
function signedNotice(string $key, string $response = '0000'): array {
    $sender = new RedsysAPI();
    foreach ([
        'Ds_Order' => '123456789012',
        'Ds_Amount' => '8000',
        'Ds_Response' => $response,
        'Ds_MerchantCode' => '123456789',
        'Ds_Terminal' => '001',
        'Ds_Currency' => '978',
        'Ds_TransactionType' => '0',
    ] as $name => $value) {
        $sender->setParameter($name, $value);
    }
    $parameters = $sender->createMerchantParameters();
    return [
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        'Ds_MerchantParameters' => $parameters,
        'Ds_Signature' => $sender->createMerchantSignatureNotif($key, $parameters),
    ];
}

$key = base64_encode(str_repeat('K', 24)); // Synthetic, never a real merchant key.
$post = signedNotice($key);
$verified = GroupLegacyCallbackVerifier::verify($post, $key, '123456789', '1');
expect($verified['amount_cents'] === 8000 && $verified['response_code'] === '0000', 'signed amount/response');
expect($verified['order'] === '123456789012', 'signed order');
$invalid = $post;
$invalid['Ds_Signature'] = str_repeat('A', 44);
denied(fn () => GroupLegacyCallbackVerifier::verify($invalid, $key, '123456789', '1'), 'forged signature');
$invalid = $post;
$invalid['Ds_SignatureVersion'] = 'HMAC_SHA512_V2';
denied(fn () => GroupLegacyCallbackVerifier::verify($invalid, $key, '123456789', '1'), 'V2 downgrade');
denied(fn () => GroupLegacyCallbackVerifier::verify($post, $key, '987654321', '1'), 'merchant mismatch');
denied(fn () => GroupLegacyCallbackVerifier::verify($post, $key, '123456789', '2'), 'terminal mismatch');
denied(fn () => GroupLegacyCallbackVerifier::verify($post, '', '123456789', '1'), 'missing secret');

// Authoritative evidence is signed, never the GET page link.
$dir = sys_get_temp_dir() . '/group-v1-review-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700) || !chmod($dir, 0700)) {
    throw new RuntimeException('Could not create isolated test directory');
}
putenv('SIF_GROUP_LEGACY_REVIEW_DIR=' . $dir);
$_SERVER['DOCUMENT_ROOT'] = $dir . '/public'; // Not the private review directory.
try {
    $tamperedQuery = ['idPag' => '999', 'order' => '0000', 'import' => '999999.99',
        'dni' => 'NOT-SIGNED', 'tipusInsc' => 'G'];
    $first = GroupLegacyReviewInbox::store($verified, $tamperedQuery, $post);
    expect($first['stored'] === true, 'first signed receipt is preserved');
    $duplicate = GroupLegacyReviewInbox::store($verified,
        ['idPag' => '1', 'order' => $verified['order']], $post);
    expect($duplicate['stored'] === false, 'signed replay deduplicated');
    $alternativeEncoding = $post;
    $alternativeEncoding['Ds_Signature'] = rtrim((string) $post['Ds_Signature'], '=');
    $alternativeVerified = GroupLegacyCallbackVerifier::verify(
        $alternativeEncoding, $key, '123456789', '1'
    );
    expect(GroupLegacyReviewInbox::store($alternativeVerified, $tamperedQuery, $alternativeEncoding)['stored'] === false,
        'same signed MAC with equivalent encoding remains one immutable receipt');
    $arrayQueryReplay = GroupLegacyReviewInbox::store($verified,
        ['idPag' => ['malformed'], 'order' => ['malformed'], 'dni' => ['untrusted']], $post);
    expect($arrayQueryReplay['stored'] === false, 'unsigned array query cannot block signed replay');
    $files = glob($dir . '/*.json');
    expect(is_array($files) && count($files) === 1, 'one file per identical signed notice');
    $saved = json_decode((string) file_get_contents($files[0]), true);
    expect($saved['status'] === 'REVIEW_REQUIRED'
        && $saved['auto_ledger_write'] === false
        && $saved['settlement_authorized'] === false, 'no automatic settlement');
    expect($saved['untrusted_query_order_matches'] === false, 'GET order never authoritative');
    expect(!isset($saved['dni']) && !str_contains((string) file_get_contents($files[0]), 'NOT-SIGNED'),
        'untrusted PII not persisted');

    $declined = signedNotice($key, '0190');
    $declinedReceipt = GroupLegacyCallbackVerifier::verify($declined, $key, '123456789', '1');
    expect($declinedReceipt['response_code'] === '0190', 'declined signed notice retained');
    GroupLegacyReviewInbox::store($declinedReceipt, [], $declined);
    expect(count(glob($dir . '/*.json')) === 2, 'contradictory callbacks stored separately');

    putenv('SIF_GROUP_LEGACY_REVIEW_DIR=' . $dir . '/public');
    mkdir($dir . '/public', 0700);
    denied(fn () => GroupLegacyReviewInbox::store($verified, [], $post), 'document root rejected');
} finally {
    foreach (glob($dir . '/*.json') ?: [] as $file) unlink($file);
    @rmdir($dir . '/public');
    @rmdir($dir);
    putenv('SIF_GROUP_LEGACY_REVIEW_DIR');
}
echo "PASS GRUP V1 signature and private review inbox tests (no DB, no SMTP, no Redsys live)\n";
