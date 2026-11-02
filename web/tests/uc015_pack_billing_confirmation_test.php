<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/PackCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/PackBillingScope.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/app/inc/PackBillingConfirmation.php';

ob_start();
$previous = getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
$previousUc087Gate = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=uc015-local-pack-test-secret-at-least-32-characters');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED'); // Synthetic OFF, restored in finally.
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
    $csrf = PackBillingConfirmation::begin($scope, $token, $payer);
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
    // UC087 / #1006: one receipt may declare a payer different from
    // the fiscal recipient. A 121-character AEAT name is editable only
    // after a valid CSRF and must not leave an earlier nonce payable.
    $nameCsrf = PackBillingConfirmation::begin($scope, $token, $payer);
    $tooLongName = $billing;
    $tooLongName['name'] = str_repeat('É', 121);
    $editableError = null;
    try {
        PackBillingConfirmation::confirm($scope, $token, $nameCsrf, $tooLongName);
    } catch (RuntimeException $exception) {
        $editableError = $exception;
    }
    packCheck($editableError instanceof RuntimeException
        && $editableError->getMessage() === 'BILLING_FIELD_INVALID_name'
        && CourseBillingConfirmation::validationMessage($editableError) !== null,
        '121 Unicode recipient is recoverable after authenticated CSRF');
    $validName = $billing;
    $validName['name'] = str_repeat('É', 120);
    $okName = PackBillingConfirmation::confirm($scope, $token, $nameCsrf, $validName);
    $confirmedName = PackBillingConfirmation::requireConfirmed($scope, $token, $okName['nonce']);
    packCheck($confirmedName['billing']['name'] === $validName['name'],
        '120 Unicode recipient can be reconfirmed for the same IDPAG');

    $abroadNif = $billing;
    $abroadNif['country'] = 'FR';
    $abroadNif['id_type'] = 'NIF';
    $abroadNif['nif'] = 'B12345678';
    $abroadCsrf = PackBillingConfirmation::begin($scope, $token, $payer);
    $okAbroad = PackBillingConfirmation::confirm($scope, $token, $abroadCsrf, $abroadNif);
    $confirmedAbroad = PackBillingConfirmation::requireConfirmed($scope, $token, $okAbroad['nonce']);
    packCheck($confirmedAbroad['billing']['id_type'] === 'NIF',
        'foreign domicile with explicitly declared Spanish NIF remains representable');

    $international = $abroadNif;
    $international['nif'] = 'P-1234/7';
    $international['id_type'] = '03';
    $international['id_country'] = 'FR';
    $foreignError = null;
    try {
        PackBillingConfirmation::confirm($scope, $token, $abroadCsrf, $international);
    } catch (RuntimeException $exception) {
        $foreignError = $exception;
    }
    packCheck($foreignError instanceof RuntimeException
        && $foreignError->getMessage() === 'BILLING_IDENTIFICATION_REVIEW_REQUIRED'
        && CourseBillingConfirmation::validationMessage($foreignError) !== null,
        'IDOtro OFF gives an authenticated recoverable review message');
    packReject(fn() => PackBillingConfirmation::requireConfirmed(
        $scope, $token, $okAbroad['nonce']));
    packCheck(true, 'IDOtro OFF correction revokes previous NIF consent nonce');


    // UC-128 / #1386: real owner sessions, no DB or HTTP. The page test covers
    // action-key parsing; false represents an absent/noncanonical action.
    $otherApproved = $approved;
    $otherApproved['idpag'] = 941;
    $otherApproved['snapshot']['payment']['idpag'] = 941;
    foreach ($otherApproved['snapshot']['items'] as &$item) {
        $item['inscription']['IDPAG'] = 941;
        $item['inscription']['ID'] += 10;
    }
    unset($item);
    $otherScope = PackBillingScope::fromApproved($otherApproved);
    $otherToken = PackCheckoutToken::issue(941);
    $otherCsrf = PackBillingConfirmation::begin($otherScope, $otherToken, $payer);
    $otherConsent = PackBillingConfirmation::confirm($otherScope, $otherToken, $otherCsrf, $billing);
    $correctionCsrf = PackBillingConfirmation::begin($scope, $token, $payer);
    $changedScope = PackBillingScope::fromApproved($changed);
    $malformedCorrections = [
        ['billing array', array_replace($billing, ['name' => ['spoofed']]), $payer, true],
        ['missing billing', array_replace($billing, ['name' => null]), $payer, true],
        ['identity array', array_replace($billing, ['id_type' => ['NIF']]), $payer, true],
        ['payer name array', $billing, array_replace($payer, ['name' => ['spoofed']]), true],
        ['payer document missing', $billing, array_replace($payer, ['document' => null]), true],
        ['invisible payer', $billing, array_replace($payer, ['name' => "\u{200B}"]), true],
        ['malformed or missing action', $billing, $payer, false],
    ];
    foreach ($malformedCorrections as [$label, $rawBilling, $rawPayer, $actionValid]) {
        $beforeCorrection = PackBillingConfirmation::confirm(
            $scope, $token, $correctionCsrf, $billing, $payer
        );
        foreach ([
            [$scope, str_repeat('0', 64), 'forged CSRF'],
            [$changedScope, $correctionCsrf, 'changed scope'],
        ] as [$attemptScope, $attemptCsrf, $authLabel]) {
            $authError = null;
            try {
                PackBillingConfirmation::confirm(
                    $attemptScope, $token, $attemptCsrf, $rawBilling, $rawPayer, $actionValid
                );
            } catch (RuntimeException $error) {
                $authError = $error;
            }
            packCheck($authError instanceof RuntimeException
                && $authError->getMessage() === 'PACK_BILLING_CONFIRMATION_STALE',
                $label . ': ' . $authLabel . ' is denied before field validation');
            packCheck(PackBillingConfirmation::requireConfirmed(
                $scope, $token, $beforeCorrection['nonce']
            )['pack_scope'] === $scope['pack_scope'],
                $label . ': ' . $authLabel . ' cannot revoke valid consent');
        }
        $correctionError = null;
        try {
            PackBillingConfirmation::confirm(
                $scope, $token, $correctionCsrf, $rawBilling, $rawPayer, $actionValid
            );
        } catch (RuntimeException $error) {
            $correctionError = $error;
        }
        packCheck($correctionError instanceof RuntimeException, $label . ': correction denied');
        if (!$actionValid) {
            packCheck($correctionError->getMessage() === 'PACK_BILLING_CONFIRMATION_POST_MALFORMED',
                'invalid action has a terminal non-recoverable error');
        }
        packReject(fn() => PackBillingConfirmation::requireConfirmed(
            $scope, $token, $beforeCorrection['nonce']));
        packCheck(true, $label . ': prior nonce revoked after authenticated malformed correction');
        packCheck(PackBillingConfirmation::requireConfirmed(
            $otherScope, $otherToken, $otherConsent['nonce']
        )['pack_scope'] === $otherScope['pack_scope'], $label . ': unrelated PACK remains confirmed');
    }
    $reconfirmed = PackBillingConfirmation::confirm(
        $scope, $token, $correctionCsrf, $billing, $payer
    );
    packCheck(PackBillingConfirmation::requireConfirmed(
        $scope, $token, $reconfirmed['nonce']
    )['billing']['name'] === $billing['name'], 'valid correction can confirm again after rejection');

    echo "UC015 PACK billing confirmation: {$count} checks PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($previous === false) putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
    else putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . $previous);
    if ($previousUc087Gate === false) putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
    else putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $previousUc087Gate);
    ob_end_flush();
}
