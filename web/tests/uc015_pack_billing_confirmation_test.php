<?php
declare(strict_types=1);

require dirname(__DIR__) . '/PackCheckoutToken.php';
require dirname(__DIR__) . '/inc/PackBillingScope.php';
require dirname(__DIR__) . '/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/inc/PackBillingConfirmation.php';

ob_start();
$previous = getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=uc015-local-pack-test-secret-at-least-32-characters');
$count = 0;
function packCheck(bool $condition, string $message): void {
    global $count;
    if (!$condition) throw new RuntimeException($message);
    ++$count;
}
function packReject(callable $action): void {
    try { $action(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Expected PACK rejection');
}
try {
    $token = PackCheckoutToken::issue(940);
    packCheck(PackCheckoutToken::verify($token)['idpag'] === 940, 'valid signed token');
    $snapshot = [
        'pack' => ['ID_PACK' => 21, 'TITOL' => 'Pack', 'CODI' => 'PACK21'],
        'billing' => ['name' => 'Titular Original', 'nif' => '12345678Z', 'address' => 'Carrer 1', 'cp' => '17001', 'city' => 'Girona', 'country' => 'ES', 'email' => 'comprador@example.org'],
        'items' => [
            ['ordinal' => 1, 'inscription' => ['ID' => 701, 'IDPAG' => 940, 'TOTAL' => '60.00']],
            ['ordinal' => 2, 'inscription' => ['ID' => 702, 'IDPAG' => 940, 'TOTAL' => '60.00']],
        ],
        'payment' => ['idpag' => 940, 'amount' => '120.00'],
    ];
    $approved = ['idpag' => 940, 'pack_id' => 21, 'payment_amount' => '120.00', 'snapshot' => $snapshot];
    $scope = PackBillingScope::fromApproved($approved);
    packCheck($scope['pack_scope']['inscription_ids'] === [701, 702], 'whole pack scope');
    $payer = ['name' => 'Persona Pagadora', 'document' => '12345678Z'];
    $billing = ['name' => 'Empresa Facturable', 'nif' => 'B12345678', 'address' => 'Carrer Fiscal 12', 'cp' => '17001', 'city' => 'Girona', 'province' => 'Girona', 'country' => 'ES', 'email' => 'fiscal@example.org'];
    // Array-valued POST data must not become the literal "Array" payer ID.
    foreach ([
        ['name' => [], 'document' => '12345678Z'],
        ['name' => 'Persona Pagadora', 'document' => []],
    ] as $forgedPayer) {
        try {
            PackBillingConfirmation::begin($scope, $token, $forgedPayer);
            throw new RuntimeException('Array-valued payer was accepted');
        } catch (RuntimeException $error) {
            packCheck($error->getMessage() === 'PACK_DECLARED_PAYER_INVALID',
                'PACK begin rejects array-valued payer before session');
        }
    }
    $csrf = PackBillingConfirmation::begin($scope, $token, $payer);
    // A bad CSRF takes precedence over correctable fiscal fields and
    // array-valued payer, exactly like the CURS/GRUP/REGAL boundaries.
    $badBilling = $billing;
    $badBilling['name'] = "Client\u{FFFE}";
    try {
        PackBillingConfirmation::confirm($scope, $token, 'invalid',
            $badBilling, ['name' => [], 'document' => []]);
        throw new RuntimeException('PACK invalid CSRF accepted');
    } catch (RuntimeException $error) {
        packCheck($error->getMessage() === 'PACK_BILLING_CONFIRMATION_STALE',
            'CSRF is validated before fiscal input or payer');
    }
    packReject(fn () => PackBillingConfirmation::confirm($scope, $token, 'invalid', $billing));
    packCheck(true, 'CSRF checked');
    $result = PackBillingConfirmation::confirm($scope, $token, $csrf, $billing);
    $confirmed = PackBillingConfirmation::requireConfirmed($scope, $token, $result['nonce']);
    packCheck($confirmed['billing']['name'] !== $confirmed['payer']['name'], 'payer separate from billing');
    packReject(fn () => PackBillingConfirmation::requireConfirmed($scope, $token, str_repeat('a', 64)));
    packCheck(true, 'invalid nonce');
    $changed = $approved;
    $changed['snapshot']['items'][1]['inscription']['TOTAL'] = '61.00';
    packReject(fn () => PackBillingConfirmation::requireConfirmed(PackBillingScope::fromApproved($changed), $token, $result['nonce']));
    packCheck(true, 'scope fingerprint changed');
    PackBillingConfirmation::begin($scope, $token, $payer);
    packReject(fn () => PackBillingConfirmation::requireConfirmed($scope, $token, $result['nonce']));
    packCheck(true, 'second confirmation replaces first nonce');
    $csrfEdited = PackBillingConfirmation::begin($scope, $token, $payer);
    packReject(fn () => PackBillingConfirmation::confirm(
        $scope, $token, $csrfEdited, $billing,
        ['name' => 'A', 'document' => 'invalid!']
    ));
    packCheck(true, 'invalid independently declared payer rejected');
    foreach ([
        ['name' => [], 'document' => 'B12345678'],
        ['name' => 'Escola Pagadora', 'document' => []],
        ['name' => "Esco\u{FFFE}la", 'document' => 'B12345678'],
    ] as $badPayer) {
        try {
            PackBillingConfirmation::confirm($scope, $token, $csrfEdited,
                $billing, $badPayer);
            throw new RuntimeException('PACK invalid declared payer accepted');
        } catch (RuntimeException $error) {
            packCheck($error->getMessage() === 'PACK_DECLARED_PAYER_INVALID',
                'PACK confirmed payer rejects array or XML-illegal name');
        }
    }
    $edited = PackBillingConfirmation::confirm(
        $scope, $token, $csrfEdited, $billing,
        ['name' => 'Escola Pagadora', 'document' => 'B12345678']
    );
    $editedConfirmed = PackBillingConfirmation::requireConfirmed($scope, $token, $edited['nonce']);
    packCheck($editedConfirmed['payer']['document'] === 'B12345678'
        && $editedConfirmed['payer']['source'] === 'PAY_CHECKOUT_DECLARED',
        'payer editor stored only under valid CSRF');
    packCheck($editedConfirmed['billing']['nif'] === 'B12345678'
        && $editedConfirmed['billing']['name'] === 'Empresa Facturable'
        && $editedConfirmed['payer']['name'] === 'Escola Pagadora',
        'declared payer remains independent of fiscal billing');
    echo "UC015 PACK billing confirmation: {$count}/16 checks PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($previous === false) putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
    else putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . $previous);
    ob_end_flush();
}
