<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/GiftCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/app/inc/GiftBillingConfirmation.php';
require dirname(__DIR__) . '/app/inc/GiftBillingScopeReader.php';

ob_start();
$old = getenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET');
putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=gift-fiscal-confirmation-contract-test-secret-32-plus');
$passed = 0;
function giftCheck(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException($label);
    ++$passed;
}
function giftReject(callable $call): void
{
    try { $call(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Unconfirmed gift payment was accepted');
}

try {
    // Identical canonical cents at WEB/PAY and at the SIF source boundary.
    foreach (['120' => '120.00', '120.5' => '120.50',
              '000120.50' => '120.50', '120.50' => '120.50'] as $raw => $canonical) {
        giftCheck(GiftBillingScopeReader::canonicalAmount((string) $raw) === $canonical,
            'canonical gift amount ' . $raw);
    }
    foreach (['120,00', '120.004', '120.000', '1e2', 120.004, null, '0'] as $bad) {
        giftReject(fn () => GiftBillingScopeReader::canonicalAmount($bad));
        giftCheck(true, 'invalid gift amount rejected');
    }
    $token = GiftCheckoutToken::issue(77);
    giftCheck(GiftCheckoutToken::verify($token) === 77, 'signed gift token verified');
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=<placeholder-with-at-least-32-characters>');
    giftReject(fn () => GiftCheckoutToken::issue(77));
    giftCheck(true, 'sample placeholder cannot sign token');
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=gift-fiscal-confirmation-contract-test-secret-32-plus');
    $scope = [
        'gift_scope' => [
            'gift_id' => 77,
            'amount' => '120.00',
            'code_sha256' => hash('sha256', 'REGAL-77'),
        ],
        'amount' => '120.00',
    ];
    $payer = ['name' => 'Persona Pagadora', 'document' => '12345678Z'];
    $billing = [
        'name' => 'Destinatari Factura', 'nif' => 'B12345678',
        'address' => 'Carrer Fiscal 10', 'cp' => '17001',
        'city' => 'Girona', 'province' => 'Girona',
        'country' => 'ES', 'email' => 'factures@example.org',
    ];
    // UC-128: payer name min/max are Unicode characters, not UTF-8 bytes.
    foreach (['À', str_repeat('À', 151)] as $invalidName) {
        giftReject(fn () => GiftBillingConfirmation::begin($scope, $token,
            ['name' => $invalidName, 'document' => '12345678Z']));
        giftCheck(true, '1 or 151 Unicode payer characters are rejected');
    }
    foreach (['Àè', str_repeat('À', 150)] as $validName) {
        $unicodeCsrf = GiftBillingConfirmation::begin($scope, $token,
            ['name' => $validName, 'document' => '12345678Z']);
        giftCheck(preg_match('/^[a-f0-9]{64}$/D', $unicodeCsrf) === 1,
            '2 or 150 accented payer characters are accepted');
    }
    foreach (["Persona\u{200B}Pagadora", "Persona\u{202E}Pagadora",
              "Persona\u{FFFE}Pagadora"] as $spoofedPayer) {
        giftReject(fn () => GiftBillingConfirmation::begin($scope, $token,
            ['name' => $spoofedPayer, 'document' => '12345678Z']));
        giftCheck(true, 'Embedded invisible or XML noncharacter payer refused');
    }
    // UC087: payer transport must not reject short or slash-bearing documents
    // accepted by SIF, and must not alter the confirmed fiscal recipient.
    foreach (['abc' => 'ABC', 'ab12' => 'AB12', 'ab/12' => 'AB/12', str_repeat('A', 30) => str_repeat('A', 30)] as $rawDocument => $expectedDocument) {
        $typedCsrf = GiftBillingConfirmation::begin($scope, $token, ['name' => $payer['name'], 'document' => $rawDocument]);
        $typedResult = GiftBillingConfirmation::confirm($scope, $token, $typedCsrf, $billing);
        $typedRecord = GiftBillingConfirmation::requireConfirmed($scope, $token, $typedResult['nonce']);
        giftCheck($typedRecord['payer']['document'] === $expectedDocument, 'declared payer document preserved');
        giftCheck($typedRecord['billing']['nif'] === $billing['nif'], 'fiscal document remains independent');
    }
    foreach (['AB', str_repeat('A', 31), 'A<B', 'A@B', "AB\nCD"] as $invalidDocument) {
        giftReject(fn () => GiftBillingConfirmation::begin($scope, $token, ['name' => $payer['name'], 'document' => $invalidDocument]));
        giftCheck(true, 'invalid declared payer document rejected');
    }
    $csrf = GiftBillingConfirmation::begin($scope, $token, $payer);
    giftCheck(preg_match('/^[0-9a-f]{64}$/D', $csrf) === 1, 'CSRF created');
    giftReject(fn () => GiftBillingConfirmation::confirm($scope, $token, 'forged', $billing));
    giftCheck(true, 'forged CSRF refused');
    $confirm = GiftBillingConfirmation::confirm($scope, $token, $csrf, $billing);
    $record = GiftBillingConfirmation::requireConfirmed($scope, $token, $confirm['nonce']);
    giftReject(fn () => GiftBillingConfirmation::confirm($scope, $token, $csrf, [
        ...$billing, 'name' => 'Substitució Il·legal',
    ]));
    giftCheck(true, 'confirmed fiscal recipient cannot be overwritten with reused CSRF');
    giftCheck(
        GiftBillingConfirmation::requireConfirmed($scope, $token, $confirm['nonce'])['billing']['name']
            === $billing['name'],
        'original confirmed fiscal recipient remains intact'
    );
    giftCheck($record['billing']['name'] !== $record['payer']['name'], 'fiscal recipient separate from payer');
    giftCheck($record['gift_scope']['gift_id'] === 77, 'gift ID frozen');
    giftReject(fn () => GiftBillingConfirmation::requireConfirmed(
        $scope, $token, str_repeat('a', 64)
    ));
    giftCheck(true, 'tampered nonce rejected');
    $other = $scope;
    $other['gift_scope']['amount'] = $other['amount'] = '121.00';
    giftReject(fn () => GiftBillingConfirmation::requireConfirmed(
        $other, $token, $confirm['nonce']
    ));
    giftCheck(true, 'amount changed requires confirmation');
    $other = $scope;
    $other['gift_scope']['code_sha256'] = str_repeat('0', 64);
    giftReject(fn () => GiftBillingConfirmation::requireConfirmed(
        $other, $token, $confirm['nonce']
    ));
    giftCheck(true, 'gift code fingerprint changed rejected');
    GiftBillingConfirmation::begin($scope, $token, $payer);
    giftReject(fn () => GiftBillingConfirmation::requireConfirmed(
        $scope, $token, $confirm['nonce']
    ));
    giftCheck(true, 'new confirmation supersedes old nonce');
    echo "UC017 gift billing confirmation {$passed} checks PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($old === false) putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET');
    else putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=' . $old);
    ob_end_flush();
}
