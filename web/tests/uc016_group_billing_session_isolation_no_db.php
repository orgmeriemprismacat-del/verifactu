<?php

declare(strict_types=1);

/** UC-016: real GRUP billing confirmation session/CSRF with no DB/HTTP. */
require dirname(__DIR__) . '/app/GroupCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/app/inc/GroupBillingConfirmation.php';

ob_start();
$secretBefore = getenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET');
putenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET=uc016-isolated-session-secret-at-least-32-characters');
$pass = 0;
$check = static function (bool $condition, string $label) use (&$pass): void {
    if (!$condition) throw new RuntimeException('UC016_SESSION_FAIL: ' . $label);
    ++$pass;
};
$reject = static function (callable $action, string $expected, string $label) use ($check): void {
    try {
        $action();
    } catch (RuntimeException $error) {
        $check($error->getMessage() === $expected, $label);
        return;
    }
    throw new RuntimeException('UC016_SESSION_UNSAFE: ' . $label);
};
$billing = [
    'name' => 'Destinatari Fiscal', 'nif' => 'B12345678',
    'address' => 'Carrer de Prova 5', 'cp' => '17001',
    'city' => 'Girona', 'province' => 'Girona',
    'country' => 'ES', 'email' => 'facturacio@example.invalid',
];
$payer = ['name' => 'Responsable Grup', 'document' => '12345678Z'];
$mkScope = static fn(int $idpag, string $amount = '80.00'): array => [
    'amount' => $amount,
    'group_scope' => [
        'idpag' => $idpag, 'amount' => $amount,
        'inscription_ids' => [$idpag + 1000, $idpag + 1001],
    ],
];

try {
    $a = $mkScope(940);
    $b = $mkScope(941);
    $tokenA = GroupCheckoutToken::issue(940);
    $tokenB = GroupCheckoutToken::issue(941);

    $csrfA = GroupBillingConfirmation::begin($a, $tokenA, $payer);
    $csrfB = GroupBillingConfirmation::begin($b, $tokenB, $payer);
    $check($csrfA !== $csrfB && strlen($csrfA) === 64, 'independent CSRF for two groups');
    $reject(static fn() => GroupBillingConfirmation::confirm(
        $a, $tokenA, $csrfB, ['name' => ['bad']]
    ), 'GROUP_BILLING_CONFIRMATION_STALE',
        'CSRF checked BEFORE inspecting forged array-valued fiscal inputs');

    $verifiedA = GroupBillingConfirmation::confirm($a, $tokenA, $csrfA, $billing);
    $verifiedB = GroupBillingConfirmation::confirm($b, $tokenB, $csrfB, $billing);
    $check($verifiedA['nonce'] !== $verifiedB['nonce'], 'distinct per-group fiscal nonces');
    $check(GroupBillingConfirmation::requireConfirmed($a, $tokenA, $verifiedA['nonce'])['group_scope']
        === $a['group_scope'], 'first group remains confirmed after second tab');
    $check(GroupBillingConfirmation::requireConfirmed($b, $tokenB, $verifiedB['nonce'])['group_scope']
        === $b['group_scope'], 'second group remains confirmed independently');

    $reject(static fn() => GroupBillingConfirmation::requireConfirmed(
        $a, $tokenA, $verifiedB['nonce']
    ), 'GROUP_BILLING_CONFIRMATION_REQUIRED', 'cannot swap confirmed nonces across groups');

    $csrfA2 = GroupBillingConfirmation::begin($a, $tokenA, $payer);
    $check($csrfA2 !== $csrfA, 'reopening same IDPAG rotates CSRF');
    $reject(static fn() => GroupBillingConfirmation::confirm(
        $a, $tokenA, $csrfA, $billing
    ), 'GROUP_BILLING_CONFIRMATION_STALE', 'old same-IDPAG CSRF revoked');
    $reject(static fn() => GroupBillingConfirmation::requireConfirmed(
        $a, $tokenA, $verifiedA['nonce']
    ), 'GROUP_BILLING_CONFIRMATION_REQUIRED', 'old same-IDPAG nonce revoked');
    $check(GroupBillingConfirmation::requireConfirmed(
        $b, $tokenB, $verifiedB['nonce']
    )['group_scope'] === $b['group_scope'], 'other IDPAG unaffected by CSRF rotation');

    $changed = $mkScope(940, '79.00');
    $reject(static fn() => GroupBillingConfirmation::confirm(
        $changed, $tokenA, $csrfA2, $billing
    ), 'GROUP_BILLING_CONFIRMATION_STALE', 'same IDPAG but changed amount fails closed');
    $reject(static fn() => GroupBillingConfirmation::confirm(
        $a, $tokenA, $csrfA2, $billing,
        ['name' => ['bad'], 'document' => '12345678Z']
    ), 'GROUP_DECLARED_PAYER_INVALID', 'payer array rejected after valid CSRF');
    $verifiedA2 = GroupBillingConfirmation::confirm(
        $a, $tokenA, $csrfA2, $billing,
        ['name' => 'Escola Pagadora', 'document' => 'B12345678']
    );
    $check(GroupBillingConfirmation::requireConfirmed(
        $a, $tokenA, $verifiedA2['nonce']
    )['payer']['name'] === 'Escola Pagadora', 'separate validated payer retained');

    // A valid CSRF edit that fails fiscal validation must revoke ONLY that
    // IDPAG's previously payable nonce, preserving the other GRUP tab.
    $invalidBilling = $billing;
    $invalidBilling['email'] = 'not-an-email';
    $reject(static fn() => GroupBillingConfirmation::confirm(
        $a, $tokenA, $csrfA2, $invalidBilling
    ), 'BILLING_DOCUMENT_OR_EMAIL_INVALID', 'invalid fiscal edit rejected');
    $reject(static fn() => GroupBillingConfirmation::requireConfirmed(
        $a, $tokenA, $verifiedA2['nonce']
    ), 'GROUP_BILLING_CONFIRMATION_REQUIRED',
        'previous same-IDPAG fiscal nonce revoked even on invalid edit');
    $check(GroupBillingConfirmation::requireConfirmed(
        $b, $tokenB, $verifiedB['nonce']
    )['group_scope'] === $b['group_scope'],
        'invalid fiscal edit does not revoke unrelated GRUP consent');


    // UC-128 / #1386: malformed replacements cannot preserve a prior nonce.
    // These use the real session owner; HTTP parsing is covered separately.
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
        $beforeCorrection = GroupBillingConfirmation::confirm($a, $tokenA, $csrfA2, $billing, $payer);
        $reject(static fn() => GroupBillingConfirmation::confirm(
            $a, $tokenA, str_repeat('0', 64), $rawBilling, $rawPayer, $actionValid
        ), 'GROUP_BILLING_CONFIRMATION_STALE', $label . ': forged CSRF is denied first');
        $check(GroupBillingConfirmation::requireConfirmed(
            $a, $tokenA, $beforeCorrection['nonce']
        )['group_scope'] === $a['group_scope'], $label . ': forged CSRF preserves valid consent');
        $reject(static fn() => GroupBillingConfirmation::confirm(
            $changed, $tokenA, $csrfA2, $rawBilling, $rawPayer, $actionValid
        ), 'GROUP_BILLING_CONFIRMATION_STALE', $label . ': changed scope is denied first');
        $check(GroupBillingConfirmation::requireConfirmed(
            $a, $tokenA, $beforeCorrection['nonce']
        )['group_scope'] === $a['group_scope'], $label . ': changed scope cannot revoke valid consent');
        $correctionError = null;
        try {
            GroupBillingConfirmation::confirm(
                $a, $tokenA, $csrfA2, $rawBilling, $rawPayer, $actionValid
            );
        } catch (RuntimeException $error) {
            $correctionError = $error;
        }
        $check($correctionError instanceof RuntimeException, $label . ': malformed correction denied');
        if (!$actionValid) {
            $check($correctionError->getMessage() === 'GROUP_BILLING_CONFIRMATION_POST_MALFORMED',
                'invalid action has a terminal non-recoverable error');
        }
        $reject(static fn() => GroupBillingConfirmation::requireConfirmed(
            $a, $tokenA, $beforeCorrection['nonce']
        ), 'GROUP_BILLING_CONFIRMATION_REQUIRED', $label . ': previous nonce revoked');
        $check(GroupBillingConfirmation::requireConfirmed(
            $b, $tokenB, $verifiedB['nonce']
        )['group_scope'] === $b['group_scope'], $label . ': unrelated IDPAG remains confirmed');
    }

    $unicode = GroupBillingConfirmation::confirm(
        $a, $tokenA, $csrfA2, $billing,
        ['name' => 'Clínica Màrius', 'document' => 'B12345678']
    );
    $check(GroupBillingConfirmation::requireConfirmed(
        $a, $tokenA, $unicode['nonce']
    )['payer']['name'] === 'Clínica Màrius',
        'Unicode payer name retained under current-main fiscal rules');
    $reject(static fn() => GroupBillingConfirmation::confirm(
        $a, $tokenA, $csrfA2, $billing,
        ['name' => "Pagador\u{200E} Invisible", 'document' => 'B12345678']
    ), 'GROUP_DECLARED_PAYER_INVALID',
        'invisible bidi control cannot enter the confirmed payer');
    $reject(static fn() => GroupBillingConfirmation::requireConfirmed(
        $a, $tokenA, $unicode['nonce']
    ), 'GROUP_BILLING_CONFIRMATION_REQUIRED',
        'unsafe payer resubmission revokes its own previous fiscal nonce');


    // Older single-slot confirmations already in the browser remain readable
    // until their existing token expires; a new begin upgrades the storage.
    $legacyToken = GroupCheckoutToken::issue(952);
    $legacyScope = $mkScope(952);
    $legacyCsrf = bin2hex(random_bytes(32));
    if (!session_start()) throw new RuntimeException('SESSION_OPEN_FAILED');
    $_SESSION['uc014_group_billing_confirmation_v1'] = [
        'key' => hash('sha256', json_encode([
            $legacyToken, $legacyScope['group_scope']
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
        'csrf' => $legacyCsrf,
        'expires_at' => GroupCheckoutToken::verify($legacyToken)['expires_at'],
        'payer' => [
            'name' => 'Responsable Grup',
            'document' => '12345678Z',
            'source' => 'PAY_CHECKOUT_DECLARED',
        ],
    ];
    session_write_close();
    $legacyConfirmed = GroupBillingConfirmation::confirm(
        $legacyScope, $legacyToken, $legacyCsrf, $billing
    );
    $check(GroupBillingConfirmation::requireConfirmed(
        $legacyScope, $legacyToken, $legacyConfirmed['nonce']
    )['billing']['nif'] === 'B12345678', 'unexpired legacy confirmation remains readable');
    GroupBillingConfirmation::begin($legacyScope, $legacyToken, $payer);
    $reject(static fn() => GroupBillingConfirmation::requireConfirmed(
        $legacyScope, $legacyToken, $legacyConfirmed['nonce']
    ), 'GROUP_BILLING_CONFIRMATION_REQUIRED', 'new begin revokes old legacy nonce');

    // Bounded storage: at most eight recent distinct GRUP IDPAG slots.
    for ($idpag = 960; $idpag < 971; ++$idpag) {
        GroupBillingConfirmation::begin($mkScope($idpag), GroupCheckoutToken::issue($idpag), $payer);
    }
    if (!session_start()) throw new RuntimeException('SESSION_OPEN_FAILED');
    $entries = $_SESSION['uc014_group_billing_confirmation_v1']['entries'] ?? null;
    $check(is_array($entries) && count($entries) === 8, 'session bounded to eight GRUP scopes');
    session_write_close();

    echo "PASS UC016 GRUP billing session isolation: {$pass} assertions, no DB/network\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($secretBefore === false) putenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET');
    else putenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET=' . $secretBefore);
    ob_end_flush();
}
