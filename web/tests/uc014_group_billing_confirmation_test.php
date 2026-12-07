<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/GroupCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/app/inc/GroupBillingConfirmation.php';

$prior = getenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET');
putenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET=uc014-group-unit-test-key-with-more-than-32-chars');
$passed = 0;

function gcAssert(bool $ok, string $what): void
{
    global $passed;
    if (!$ok) throw new RuntimeException($what);
    ++$passed;
}
function gcReject(callable $test): void
{
    try { $test(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Unsafe GRUP confirmation was accepted');
}
function gcRejectCode(callable $test, string $expected): void
{
    try {
        $test();
    } catch (RuntimeException $error) {
        gcAssert($error->getMessage() === $expected,
            'GRUP expected ' . $expected . ', got ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('GRUP accepted a forbidden billing correction');
}

try {
    $token = GroupCheckoutToken::issue(940);
    gcAssert(GroupCheckoutToken::verify($token)['idpag'] === 940, 'round-trip group token');
    $changed = explode('.', $token);
    $changed[1] = '941';
    gcReject(fn () => GroupCheckoutToken::verify(implode('.', $changed)));
    gcAssert(true, 'tampered IDPAG rejected');
    $scope = [
        'amount' => '80.00',
        'group_scope' => [
            'idpag' => 940,
            'amount' => '80.00',
            'inscription_ids' => [701, 702],
        ],
    ];
    $payer = ['name' => 'Persona Pagadora', 'document' => '12345678Z'];
    $billing = [
        'name' => 'Destinatari Factura', 'nif' => 'B12345678',
        'address' => 'Carrer Fiscal 10', 'cp' => '17001',
        'city' => 'Girona', 'province' => 'Girona',
        'country' => 'ES', 'email' => 'factura@example.org',
    ];
    // UC-128: payer name min/max are Unicode characters, not UTF-8 bytes.
    foreach (['À', str_repeat('À', 151)] as $invalidName) {
        gcReject(fn () => GroupBillingConfirmation::begin($scope, $token,
            ['name' => $invalidName, 'document' => '12345678Z']));
        gcAssert(true, '1 or 151 Unicode payer characters are rejected');
    }
    foreach (['Àè', str_repeat('À', 150)] as $validName) {
        $unicodeCsrf = GroupBillingConfirmation::begin($scope, $token,
            ['name' => $validName, 'document' => '12345678Z']);
        gcAssert(preg_match('/^[a-f0-9]{64}$/D', $unicodeCsrf) === 1,
            '2 or 150 accented payer characters are accepted');
    }
    foreach (["Persona\u{200B}Pagadora", "Persona\u{202E}Pagadora",
              "Persona\u{FFFE}Pagadora"] as $spoofedPayer) {
        gcReject(fn () => GroupBillingConfirmation::begin($scope, $token,
            ['name' => $spoofedPayer, 'document' => '12345678Z']));
        gcAssert(true, 'Embedded invisible or XML noncharacter payer refused');
    }
    $csrf = GroupBillingConfirmation::begin($scope, $token, $payer);
    gcAssert(preg_match('/^[a-f0-9]{64}$/D', $csrf) === 1, 'CSRF created');
    gcReject(fn () => GroupBillingConfirmation::confirm($scope, $token, 'invalid', $billing));
    gcAssert(true, 'CSRF invalid rejected');
    $result = GroupBillingConfirmation::confirm($scope, $token, $csrf, $billing);
    $confirmed = GroupBillingConfirmation::requireConfirmed($scope, $token, $result['nonce']);
    gcAssert($confirmed['billing']['nif'] === 'B12345678'
        && $confirmed['payer']['name'] === 'Persona Pagadora'
        && $confirmed['group_scope']['inscription_ids'] === [701, 702], 'fiscal/payer/scope kept separate');
    $badFiscal = $billing;
    $badFiscal['province'] = '';
    gcRejectCode(fn () => GroupBillingConfirmation::confirm(
        $scope, $token, 'forged', $badFiscal), 'GROUP_BILLING_CONFIRMATION_STALE');
    gcAssert(GroupBillingConfirmation::requireConfirmed(
        $scope, $token, $result['nonce'])['billing'] === $billing,
        'Forged CSRF cannot revoke valid group fiscal consent');
    gcRejectCode(fn () => GroupBillingConfirmation::confirm(
        $scope, $token, $csrf, $badFiscal), 'BILLING_FIELD_INVALID_province');
    gcRejectCode(fn () => GroupBillingConfirmation::requireConfirmed(
        $scope, $token, $result['nonce']), 'GROUP_BILLING_CONFIRMATION_REQUIRED');
    $newConsent = GroupBillingConfirmation::confirm($scope, $token, $csrf, $billing);
    gcAssert(GroupBillingConfirmation::requireConfirmed(
        $scope, $token, $newConsent['nonce'])['billing'] === $billing,
        'Group corrected fiscal data receives fresh nonce');
    gcRejectCode(fn () => GroupBillingConfirmation::requireConfirmed(
        $scope, $token, $result['nonce']), 'GROUP_BILLING_CONFIRMATION_REQUIRED');
    gcReject(fn () => GroupBillingConfirmation::requireConfirmed(
        array_replace($scope, ['amount' => '79.00', 'group_scope' => array_replace(
            $scope['group_scope'], ['amount' => '79.00']
        )]), $token, $result['nonce']
    ));
    gcAssert(true, 'changed amount invalidates confirmation');
    gcReject(fn () => GroupBillingConfirmation::requireConfirmed(
        array_replace($scope, ['group_scope' => array_replace(
            $scope['group_scope'], ['inscription_ids' => [701]]
        )]), $token, $result['nonce']
    ));
    gcAssert(true, 'partial group scope invalidates confirmation');
    GroupBillingConfirmation::begin($scope, $token, $payer);
    gcReject(fn () => GroupBillingConfirmation::requireConfirmed($scope, $token, $result['nonce']));
    gcAssert(true, 'new confirmation invalidates old nonce');
    $csrfEdited = GroupBillingConfirmation::begin($scope, $token, $payer);
    gcReject(fn () => GroupBillingConfirmation::confirm(
        $scope, $token, $csrfEdited, $billing,
        ['name' => 'A', 'document' => 'bad!']
    ));
    gcAssert(true, 'invalid independently declared payer rejected');
    $edited = GroupBillingConfirmation::confirm(
        $scope, $token, $csrfEdited, $billing,
        ['name' => 'Escola Pagadora', 'document' => 'B12345678']
    );
    $editedConfirmed = GroupBillingConfirmation::requireConfirmed($scope, $token, $edited['nonce']);
    gcAssert($editedConfirmed['payer']['document'] === 'B12345678'
        && $editedConfirmed['payer']['source'] === 'PAY_CHECKOUT_DECLARED',
        'group payer editor accepted under CSRF');
    gcAssert($editedConfirmed['billing']['name'] === 'Destinatari Factura'
        && $editedConfirmed['payer']['name'] === 'Escola Pagadora',
        'group fiscal recipient remains different from payer');
    echo "Group billing contract: {$passed}/24 PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($prior === false) putenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET');
    else putenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET=' . $prior);
}
