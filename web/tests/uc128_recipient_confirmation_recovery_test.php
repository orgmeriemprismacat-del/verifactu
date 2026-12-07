<?php
declare(strict_types=1);

/**
 * UC-128 regression cases for the shared PACK/GRUP consent boundary.
 * Prepared for post-upload verification (#1150); not executed by the audit.
 * Uses real PHP sessions and token/confirmation classes, synthetic data only.
 * No HTTP, SIF API, database, Redsys, SMTP or active environment is accessed.
 */
require_once dirname(__DIR__) . '/app/inc/RecipientScopedBillingConfirmation.php';

if (session_status() !== PHP_SESSION_NONE) {
    throw new RuntimeException('Run the regression in a separate PHP CLI process');
}
$sessionDirectory = sys_get_temp_dir() . '/uc128-recipient-' . bin2hex(random_bytes(12));
if (!mkdir($sessionDirectory, 0700)) throw new RuntimeException('Cannot create isolated session directory');
$previousSession = [
    'path' => session_save_path(), 'name' => session_name(), 'id' => session_id(),
    'cookie' => session_get_cookie_params(), 'cookies' => $_COOKIE,
    'strict' => ini_get('session.use_strict_mode'),
    'only_cookies' => ini_get('session.use_only_cookies'),
];
session_save_path($sessionDirectory);
$restore = [];
foreach ([
    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET' => 'synthetic-uc128-pack-secret-at-least-32-characters',
    'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET' => 'synthetic-uc128-group-secret-at-least-32-characters',
    'SIF_UC087_IDOTRO_ISSUANCE_ENABLED' => '0',
] as $key => $value) { $restore[$key] = getenv($key); putenv($key . '=' . $value); }
$_COOKIE = [];
ob_start();
$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL UC128: ' . $label);
    ++$passed;
};
$reject = static function (callable $action, string $message, int $code, string $label) use ($check): void {
    try { $action(); }
    catch (RuntimeException $error) {
        $check($error->getMessage() === $message && $error->getCode() === $code, $label);
        return;
    }
    throw new RuntimeException('Expected UC128 rejection: ' . $label);
};
$billing = ['name' => 'Empresa Fiscal Sintetica', 'nif' => 'B12345678',
    'address' => 'Carrer Sintetic 12', 'cp' => '08001', 'city' => 'Barcelona',
    'province' => 'Barcelona', 'country' => 'ES', 'email' => 'fiscal@example.org'];
$payer = ['name' => 'Pagadora Sintetica', 'document' => '12345678Z'];
$unrelated = null;
try {
    foreach (['PACK' => 12801, 'GRUP' => 12802] as $sourceType => $idpag) {
        $scope = RecipientScopedCheckout::scope([
            'source_type' => $sourceType, 'idpag' => $idpag,
            'uuid_operation' => '33333333-3333-4333-8333-333333333333',
            'scope_sha256' => str_repeat('a', 64),
            'lines' => [['id_insc' => 701, 'uuid_line' => '11111111-1111-4111-8111-111111111111',
                'net_amount' => '50.00', 'pending_amount' => '50.00',
                'title' => 'Curs sintetic', 'recipient_key' => null]],
        ], $sourceType, $idpag);
        $token = $sourceType === 'PACK' ? PackCheckoutToken::issue($idpag) : GroupCheckoutToken::issue($idpag);
        $csrf = RecipientScopedBillingConfirmation::begin($scope, $token);
        $_COOKIE['PRISMA_BILLING'] = session_id();
        $forged = ($csrf[0] === 'a' ? 'b' : 'a') . substr($csrf, 1);
        $reject(fn() => RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $forged),
            'RECIPIENT_BILLING_CONFIRMATION_STALE', 409, "$sourceType initial forged challenge denied before recovery");
        $check(RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $csrf) === null,
            "$sourceType initial valid confirmation proceeds without recovery");

        $confirmed = RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $billing, $payer, true, 'other');
        $request = RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']);
        foreach ([true, false] as $inputValid) {
            $reject(fn() => RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $forged, $inputValid),
                'RECIPIENT_BILLING_CONFIRMATION_STALE', 409, "$sourceType forged correction does not enter recovery");
            $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope, $token, $forged, ['701'], '25.00', $billing, $payer, $inputValid, 'other'),
                'RECIPIENT_BILLING_CONFIRMATION_STALE', 409, "$sourceType forged correction does not revoke consent");
            $check(RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']) === $request,
                "$sourceType forged correction leaves the original request and nonce usable");
        }
        $check(RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $csrf) === null,
            "$sourceType unattempted correction proceeds to current scope validation");
        $reject(fn() => RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']),
            'RECIPIENT_BILLING_CONFIRMATION_REQUIRED', 409, "$sourceType valid correction revokes old consent before a SIF scope lookup");
        $check(RecipientScopedBillingConfirmation::resume($sourceType, $idpag, $token) === null,
            "$sourceType an aborted scope lookup cannot make old consent resumable");

        // A changed live scope is rejected, without restoring prior consent.
        $changedScope = $scope; $changedScope['scope_sha256'] = str_repeat('b', 64);
        $reject(fn() => RecipientScopedBillingConfirmation::confirm($changedScope, $token, $csrf, ['701'], '25.00', $billing, $payer, true, 'other'),
            'RECIPIENT_BILLING_CONFIRMATION_STALE', 409, "$sourceType changed SIF balance requires a fresh confirmation");
        $check(RecipientScopedBillingConfirmation::resume($sourceType, $idpag, $token) === null,
            "$sourceType changed scope cannot resurrect the previous fiscal recipient");

        // Invalid action and typed field shapes are parsed by the page and
        // passed as inputValid=false. These are class-boundary regressions;
        // missing/array action parsing itself requires source or HTTP checks.
        foreach (['malformed action shape', 'array billing',
            'missing billing', 'array identity', 'array payer', 'missing payer'] as $case) {
            $confirmed = RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $billing, $payer, true, 'other');
            $old = RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']);
            $badBilling = $billing; $badPayer = $payer;
            if ($case === 'array billing') $badBilling['name'] = ['Rejected array'];
            if ($case === 'missing billing') unset($badBilling['address']);
            if ($case === 'array identity') $badBilling['id_type'] = ['NIF'];
            if ($case === 'array payer') $badPayer['name'] = ['Rejected payer'];
            if ($case === 'missing payer') unset($badPayer['document']);
            $reject(fn() => RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $csrf, false),
                'RECIPIENT_CHECKOUT_POST_INVALID', 409, "$sourceType $case is rejected before any SIF scope lookup");
            $reject(fn() => RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']),
                'RECIPIENT_BILLING_CONFIRMATION_REQUIRED', 409, "$sourceType $case invalidates the old nonce");
            $check(RecipientScopedBillingConfirmation::resume($sourceType, $idpag, $token) === null,
                "$sourceType $case cannot resurrect stale fiscal consent on a fresh screen");
            $replacement = RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $billing, $payer, true, 'other');
            $new = RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $replacement['nonce']);
            $check($new['request_key'] !== $old['request_key'] && $new['billing_confirmation']['billing'] === $old['billing_confirmation']['billing'],
                "$sourceType $case permits an explicit new valid confirmation");
            // Direct callers still get the same guard after session auth.
            $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $badBilling, $badPayer, false, 'other'),
                'RECIPIENT_CHECKOUT_POST_INVALID', 409, "$sourceType $case direct confirm rejects after revocation");
            $reject(fn() => RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $replacement['nonce']),
                'RECIPIENT_BILLING_CONFIRMATION_REQUIRED', 409, "$sourceType $case direct confirm also revokes its preceding nonce");
        }

        // Fiscal validation still uses the existing minimum-data policy.
        $confirmed = RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $billing, $payer, true, 'other');
        $badBilling = $billing; $badBilling['province'] = '';
        $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $badBilling, $payer, true, 'other'),
            'BILLING_FIELD_INVALID_province', 0, "$sourceType ES province remains mandatory");
        $check(RecipientScopedBillingConfirmation::resume($sourceType, $idpag, $token) === null,
            "$sourceType recoverable fiscal error leaves no previous consent");
        $confirmed = RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $billing, $payer, true, 'other');
        $badBilling = $billing; $badBilling['name'] = ['Rejected array'];
        $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $badBilling, $payer, true, 'other'),
            'BILLING_FIELD_INVALID_name', 0, "$sourceType fiscal normalizer also rejects arrays with default inputValid");
        $check(RecipientScopedBillingConfirmation::resume($sourceType, $idpag, $token) === null,
            "$sourceType typed fiscal rejection cannot retain a resumable nonce");

        $confirmed = RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '25.00', $billing, $payer, true, 'other');
        $attempted = RecipientScopedBillingConfirmation::forLaunch($sourceType, $idpag, $token, $confirmed['nonce']);
        foreach ([true, false] as $inputValid) {
            $reject(fn() => RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $forged, $inputValid),
                'RECIPIENT_BILLING_CONFIRMATION_STALE', 409, "$sourceType forged attempted correction cannot rotate/rebind recovery");
            $check(RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']) === $attempted,
                "$sourceType forged attempted correction preserves exact fiscal data and request key");
        }
        $reject(fn() => RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $csrf, false),
            'RECIPIENT_CHECKOUT_POST_INVALID', 409, "$sourceType malformed attempted correction cannot silently resume");
        $reject(fn() => RecipientScopedBillingConfirmation::confirm($scope, $token, $csrf, ['701'], '10.00', $billing, $payer, false, 'other'),
            'RECIPIENT_PAYMENT_ALREADY_STARTED', 409, "$sourceType attempted receipt cannot be revoked by correction");
        $check(RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']) === $attempted,
            "$sourceType malformed attempted correction keeps the original nonce recoverable");

        $resumed = RecipientScopedBillingConfirmation::resumeForConfirmation($sourceType, $idpag, $token, $csrf);
        $check(is_array($resumed) && $resumed['attempted'] && $resumed['request'] === $attempted,
            "$sourceType authenticated duplicate confirmation recovers the exact attempted request");
        $check($resumed['nonce'] !== $confirmed['nonce'], "$sourceType valid recovery rotates only the transport nonce");
        $reject(fn() => RecipientScopedBillingConfirmation::requireConfirmed($sourceType, $idpag, $token, $confirmed['nonce']),
            'RECIPIENT_BILLING_CONFIRMATION_REQUIRED', 409, "$sourceType old nonce is invalid after authorized recovery");
        $check(RecipientScopedBillingConfirmation::forLaunch($sourceType, $idpag, $token, $resumed['nonce']) === $attempted,
            "$sourceType recovered launch retains amount, recipient, selection and stable request key");
        $fresh = RecipientScopedBillingConfirmation::resume($sourceType, $idpag, $token);
        $check(is_array($fresh) && $fresh['attempted'] && $fresh['request'] === $attempted,
            "$sourceType fresh-screen lost-response recovery remains available");
        $check(RecipientScopedBillingConfirmation::forLaunch($sourceType, $idpag, $token, $fresh['nonce']) === $attempted,
            "$sourceType fresh recovery cannot create a second SIF request");
        if ($unrelated !== null) {
            $check(RecipientScopedBillingConfirmation::requireConfirmed($unrelated['source_type'], $unrelated['idpag'],
                $unrelated['token'], $unrelated['nonce']) === $unrelated['request'],
                'GRUP corrections do not alter an independent PACK consent');
        }
        $unrelated = ['source_type' => $sourceType, 'idpag' => $idpag, 'token' => $token,
            'nonce' => $fresh['nonce'], 'request' => $attempted];
    }
    echo "UC128 recipient confirmation recovery: {$passed} PASS (native PHP sessions, no HTTP/database).\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach ($restore as $key => $value) { if ($value === false) putenv($key); else putenv($key . '=' . $value); }
    $_COOKIE = $previousSession['cookies'];
    session_id($previousSession['id']);
    session_name($previousSession['name']);
    session_save_path($previousSession['path']);
    session_set_cookie_params($previousSession['cookie']);
    ini_set('session.use_strict_mode', $previousSession['strict']);
    ini_set('session.use_only_cookies', $previousSession['only_cookies']);
    foreach (glob($sessionDirectory . '/sess_*') ?: [] as $ownedSession) unlink($ownedSession);
    rmdir($sessionDirectory);
    ob_end_flush();
}
