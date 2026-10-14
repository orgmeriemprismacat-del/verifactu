<?php
declare(strict_types=1);

// Pure PHP regression test: no DB, emails, network, fiscal issuance or secrets.
require_once dirname(__DIR__) . '/inc/apiRedsys.php';
require_once dirname(__DIR__) . '/inc/LegacyRedsysCallbackVerifier.php';
require_once dirname(__DIR__) . '/inc/LegacyRedsysReviewInbox.php';

function check(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
}
function rejected(callable $operation, string $name): void {
    try { $operation(); } catch (Throwable $e) { return; }
    throw new RuntimeException('Expected rejection: ' . $name);
}
function signed(string $key, string $version, array $fields): array {
    $encoded = $version === 'HMAC_SHA512_V2'
        ? rtrim(strtr(base64_encode(json_encode($fields, JSON_THROW_ON_ERROR)), '+/', '-_'), '=')
        : base64_encode(json_encode($fields, JSON_THROW_ON_ERROR));
    $api = new RedsysAPI();
    return [
        'Ds_SignatureVersion' => $version,
        'Ds_MerchantParameters' => $encoded,
        'Ds_Signature' => $api->createMerchantSignatureNotifForVersion($key, $encoded, $version),
    ];
}
$secret = base64_encode(random_bytes(24));
putenv('REDSYS_MERCHANT_KEY=' . $secret);
putenv('REDSYS_LEGACY_MERCHANT_KEY=');
putenv('REDSYS_MERCHANT_CODE=999008881');
putenv('REDSYS_TERMINAL=1');
$dir = sys_get_temp_dir() . '/legacy-redsys-' . bin2hex(random_bytes(8));
check(mkdir($dir, 0700), 'private temp directory');
putenv('SIF_REDSYS_LEGACY_REVIEW_DIR=' . $dir);
$_SERVER['DOCUMENT_ROOT'] = '/no-such-web-root';
$fields = [
    'Ds_Order' => '123456789012',
    'Ds_Amount' => '12990',
    'Ds_Response' => '0000',
    'Ds_MerchantCode' => '999008881',
    'Ds_Terminal' => '1',
    'Ds_Currency' => '978',
    'Ds_TransactionType' => '0',
    'Ds_MerchantData' => 'legacy',
];
$query = ['order' => '123456789012', 'idPag' => '99', 'import' => '129.90', 'tipusInsc' => 'G'];
try {
    $post = signed($secret, 'HMAC_SHA256_V1', $fields);
    $receipt = LegacyRedsysCallbackVerifier::verify($post, $query, 'GROUP');
    check($receipt['authorized'] && $receipt['amount'] === '129.90', 'V1 verified amount');
    $packQuery = $query;
    $packQuery['tipusInsc'] = 'P';
    $packReceipt = LegacyRedsysCallbackVerifier::verify($post, $packQuery, 'GROUP_PACK');
    check($packReceipt['channel'] === 'GROUP_PACK'
        && $packReceipt['legacy_query_mismatches'] === [], 'legacy PACK receipt kept under shared route');

    $stored = LegacyRedsysReviewInbox::store($receipt, $post, $query);
    check($stored['stored'] === true, 'first receipt persisted');
    check(LegacyRedsysReviewInbox::store($receipt, $post, $query)['stored'] === false, 'exact replay');
    $equivalentMac = $post;
    $equivalentMac['Ds_Signature'] = rtrim((string) $post['Ds_Signature'], '=');
    $equivalentVerified = LegacyRedsysCallbackVerifier::verify($equivalentMac, $query, 'GROUP');
    check(LegacyRedsysReviewInbox::store($equivalentVerified, $equivalentMac, $query)['stored'] === false,
        'same signed MAC with different Base64 padding is one receipt');
    $files = glob($dir . '/*.json');
    check(count($files) === 1, 'only one replay receipt');
    $doc = json_decode((string) file_get_contents($files[0]), true, 16, JSON_THROW_ON_ERROR);
    check($doc['status'] === 'REVIEW_REQUIRED'
        && $doc['auto_payment_write'] === false
        && $doc['auto_invoice_write'] === false
        && $doc['auto_web_balance_write'] === false
        && $doc['untrusted_query_idpag_claim'] === '99', 'no ledger effects');
    check($doc['signed_merchant_parameters'] === $post['Ds_MerchantParameters'], 'original signed bank evidence preserved');
    rejected(function () use ($post, $query) {
        $bad = $post;
        $bad['Ds_Signature'] = base64_encode(random_bytes(32));
        LegacyRedsysCallbackVerifier::verify($bad, $query, 'GROUP');
    }, 'invalid Redsys signature');
    rejected(function () use ($post, $query) {
        $bad = $post;
        $bad['Ds_SignatureVersion'] = 'HMAC_SHA1';
        LegacyRedsysCallbackVerifier::verify($bad, $query, 'GROUP');
    }, 'unsupported signature version');
    rejected(function () use ($secret, $fields, $query) {
        $bad = $fields;
        $bad['Ds_Currency'] = '840';
        LegacyRedsysCallbackVerifier::verify(signed($secret, 'HMAC_SHA256_V1', $bad), $query, 'GROUP');
    }, 'signed currency mismatch');
    rejected(function () use ($secret, $fields, $query) {
        $bad = $fields;
        $bad['Ds_TransactionType'] = '3';
        LegacyRedsysCallbackVerifier::verify(signed($secret, 'HMAC_SHA256_V1', $bad), $query, 'GROUP');
    }, 'signed transaction type mismatch');
        // A pre-cutover callback might still use the old V1 key after rotation.
    $newKey = base64_encode(random_bytes(24));
    putenv('REDSYS_MERCHANT_KEY=' . $newKey);
    putenv('REDSYS_LEGACY_MERCHANT_KEY=' . $secret);
    check(LegacyRedsysCallbackVerifier::verify($post, $query, 'GROUP')['authorized'],
        'retired V1 MAC accepted as review evidence after key rotation');
    putenv('REDSYS_MERCHANT_KEY=' . $secret);
    putenv('REDSYS_LEGACY_MERCHANT_KEY=');

    $badAmount = $query;
    $badAmount['import'] = '1.00';
    $verifiedMismatch = LegacyRedsysCallbackVerifier::verify($post, $badAmount, 'GROUP');
    check(in_array('QUERY_AMOUNT', $verifiedMismatch['legacy_query_mismatches'], true),
        'signed receipt preserved with tampered URL amount');
    $badOrder = $query;
    $badOrder['order'] = '123456789011';
    check(in_array('QUERY_ORDER',
        LegacyRedsysCallbackVerifier::verify($post, $badOrder, 'GROUP')['legacy_query_mismatches'], true
    ), 'signed receipt preserved with tampered URL order');
    rejected(function () use ($secret,$fields,$query) {
        $bad = $fields; $bad['Ds_MerchantCode'] = '999008882';
        LegacyRedsysCallbackVerifier::verify(signed($secret,'HMAC_SHA256_V1',$bad),$query,'GROUP');
    }, 'mismatched signed merchant');
    $differentSignedAmount = $fields;
    $differentSignedAmount['Ds_Amount'] = '12991';
    check(in_array('QUERY_AMOUNT',
        LegacyRedsysCallbackVerifier::verify(
            signed($secret,'HMAC_SHA256_V1',$differentSignedAmount),$query,'GROUP'
        )['legacy_query_mismatches'],true
    ),'signed amount disagreement triggers review, not loss of bank evidence');
    rejected(function () use ($secret,$fields,$query) {
        $bad = $fields; $bad['DS_ORDER'] = '999999999999';
        LegacyRedsysCallbackVerifier::verify(signed($secret,'HMAC_SHA256_V1',$bad),$query,'GROUP');
    }, 'ambiguous order casing');
    $v2 = signed($secret, 'HMAC_SHA512_V2', $fields);
    check(LegacyRedsysCallbackVerifier::verify($v2,$query,'GROUP')['amount_cents'] === 12990,'V2 verified');
    $expiredOrRevoked = LegacyRedsysReviewInbox::store(
        LegacyRedsysCallbackVerifier::verify($v2,$query,'GROUP'), $v2, $query
    );
    check($expiredOrRevoked['stored'], 'different valid callback preserved for revocation review');
    check(count(glob($dir . '/*.json')) === 2, 'different signatures never overwrite evidence');

    // Recovery after a process crash AFTER the durable file publication:
    // retry only ACKs the committed receipt, without creating financial rows.
    check(LegacyRedsysReviewInbox::store($receipt,$post,$query)['stored'] === false,
        'post-commit replay does not reapply');
    if (function_exists('pcntl_fork')) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            try {
                LegacyRedsysReviewInbox::store($receipt,$post,$query);
                exit(0);
            } catch (Throwable $e) { exit(1); }
        }
        check($pid > 0, 'fork concurrent retry');
        check(LegacyRedsysReviewInbox::store($receipt,$post,$query)['stored'] === false, 'parent retry');
        pcntl_waitpid($pid, $status);
        check(pcntl_wexitstatus($status) === 0, 'child retry');
        check(count(glob($dir . '/*.json')) === 2, 'no double publication on concurrent retry');
    }
    // Two first deliveries of a previously unseen order race to publish the
    // same signed bank evidence. No incomplete destination may be observed.
    $freshFields = $fields;
    $freshFields['Ds_Order'] = '123456789014';
    $freshQuery = $query;
    $freshQuery['order'] = '123456789014';
    $freshPost = signed($secret, 'HMAC_SHA256_V1', $freshFields);
    $freshReceipt = LegacyRedsysCallbackVerifier::verify($freshPost, $freshQuery, 'GROUP');
    $before = count(glob($dir . '/*.json'));
    if (function_exists('pcntl_fork')) {
        $start = tempnam($dir, '.start-');
        check($start !== false, 'concurrent start marker');
        $pid = pcntl_fork();
        if ($pid === 0) {
            try {
                while (!file_exists($start . '.go')) usleep(1000);
                LegacyRedsysReviewInbox::store($freshReceipt, $freshPost, $freshQuery);
                exit(0);
            } catch (Throwable $e) {
                exit(1);
            }
        }
        check($pid > 0, 'fork fresh order');
        touch($start . '.go');
        $first = LegacyRedsysReviewInbox::store($freshReceipt, $freshPost, $freshQuery);
        check(isset($first['stored']), 'first-time concurrent receipt returned');
        pcntl_waitpid($pid, $status);
        check(pcntl_wexitstatus($status) === 0, 'fresh concurrent child');
        @unlink($start);
        @unlink($start . '.go');
    } else {
        check(LegacyRedsysReviewInbox::store($freshReceipt,$freshPost,$freshQuery)['stored'], 'fresh order');
    }
    check(count(glob($dir . '/*.json')) === $before + 1,
        'concurrent first-time callback published exactly one complete receipt');
    check(LegacyRedsysReviewInbox::store($freshReceipt,$freshPost,$freshQuery)['stored'] === false,
        'post-publication fresh replay');

    echo "PASS: V1/V2 signatures, identity, money, replay, evidence, expiry/revocation review, post-commit recovery\n";
} finally {
    foreach (glob($dir . '/*') ?: [] as $file) @unlink($file);
    @rmdir($dir);
}
