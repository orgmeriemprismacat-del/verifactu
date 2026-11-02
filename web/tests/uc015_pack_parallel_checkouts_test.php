<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/PackCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/PackBillingScope.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/app/inc/PackBillingConfirmation.php';

ob_start();
$previous = getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=uc015-parallel-checkouts-synthetic-32-byte-secret');
$checks = 0;
function parallelCheck(bool $condition, string $reason): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $reason);
    ++$checks;
}
function parallelReject(callable $action, string $reason): void
{
    global $checks;
    try {
        $action();
    } catch (RuntimeException) {
        ++$checks;
        return;
    }
    throw new RuntimeException('FAIL: expected refusal: ' . $reason);
}
function parallelRejectCode(callable $action, string $expected, string $reason): void
{
    try {
        $action();
    } catch (RuntimeException $error) {
        parallelCheck($error->getMessage() === $expected, $reason
            . ' (got ' . $error->getMessage() . ')');
        return;
    }
    throw new RuntimeException('FAIL: expected ' . $expected . ': ' . $reason);
}
function parallelScope(int $idpag): array
{
    $snapshot = [
        'pack' => ['ID_PACK' => 41, 'TITOL' => 'Pack de prova', 'CODI' => 'PACK41'],
        'billing' => [
            'name' => 'Titular Original', 'nif' => '12345678Z',
            'address' => 'Carrer del Test 1', 'cp' => '17001',
            'city' => 'Girona', 'province' => '', 'country' => 'ES',
            'email' => 'test@example.org',
        ],
        'items' => [
            ['ordinal' => 1, 'inscription' => ['ID' => $idpag * 2, 'IDPAG' => $idpag, 'TOTAL' => '60.00']],
            ['ordinal' => 2, 'inscription' => ['ID' => $idpag * 2 + 1, 'IDPAG' => $idpag, 'TOTAL' => '60.00']],
        ],
        'payment' => ['idpag' => $idpag, 'amount' => '120.00'],
    ];
    return PackBillingScope::fromApproved([
        'idpag' => $idpag, 'pack_id' => 41,
        'payment_amount' => '120.00', 'snapshot' => $snapshot,
    ]);
}
try {
    $billing = [
        'name' => 'Facturable', 'nif' => 'B12345678',
        'address' => 'Av. Fiscal 4', 'cp' => '17001',
        'city' => 'Girona', 'province' => 'Girona', 'country' => 'ES',
        'email' => 'factura@example.org',
    ];
    $payer = ['name' => 'Pagador de Prova', 'document' => '12345678Z'];
    $scopeA = parallelScope(940);
    $scopeB = parallelScope(941);
    $tokenA = PackCheckoutToken::issue(940);
    $tokenB = PackCheckoutToken::issue(941);

    // Same Unicode codepoint-length rule as UC128 PAY and signed SIF.
    foreach (['À', str_repeat('À', 151)] as $invalidUnicodeName) {
        parallelRejectCode(
            fn () => PackBillingConfirmation::begin($scopeA, $tokenA,
                ['name' => $invalidUnicodeName, 'document' => '12345678Z']),
            'PACK_DECLARED_PAYER_INVALID',
            'PACK payer name rejects 1 or 151 Unicode characters'
        );
    }
    foreach (['Àè', str_repeat('À', 150)] as $validUnicodeName) {
        $challenge = PackBillingConfirmation::begin($scopeA, $tokenA,
            ['name' => $validUnicodeName, 'document' => '12345678Z']);
        parallelCheck(preg_match('/^[a-f0-9]{64}$/D', $challenge) === 1,
            'PACK accepts 2 or 150 Unicode payer characters regardless of bytes');
    }
    $csrfA = PackBillingConfirmation::begin($scopeA, $tokenA, $payer);
    $csrfB = PackBillingConfirmation::begin($scopeB, $tokenB, $payer);
    // UC-128: fiscal/payer errors must never precede authorization. On a
    // legitimate challenge they remain correctable without a new nonce.
    $badFiscal = $billing;
    $badFiscal['email'] = 'not-an-email';
    $badPayer = ['name' => 'A', 'document' => '12345678Z'];
    foreach (['À', str_repeat('À', 151)] as $invalidUnicodeName) {
        parallelRejectCode(
            fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing,
                ['name' => $invalidUnicodeName, 'document' => '12345678Z']),
            'PACK_DECLARED_PAYER_INVALID',
            'PACK authenticated confirmation rejects 1 or 151 Unicode payer characters'
        );
    }

    foreach (["\u{00A0}\u{00A0}", "\u{200B}\u{200B}",
              "\u{E000}\u{E000}", "\u{0378}\u{0378}"] as $invisibleName) {
        $invalid = ['name' => $invisibleName, 'document' => '12345678Z'];
        parallelRejectCode(
            fn () => PackBillingConfirmation::begin($scopeA, $tokenA, $invalid),
            'PACK_DECLARED_PAYER_INVALID',
            'invisible payer cannot start a PACK confirmation'
        );
        parallelRejectCode(
            fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing, $invalid),
            'PACK_DECLARED_PAYER_INVALID',
            'invisible payer cannot obtain a PACK nonce'
        );
    }
    // XML noncharacters are not a fiscal name, even when other letters make
    // the value "nonblank". Both start and CSRF-authenticated confirmation
    // must reject them before a nonce can be issued.
    foreach (["Pagador\u{FFFE}X", "Pagador\u{FFFF}X"] as $xmlIllegal) {
        $invalid = ['name' => $xmlIllegal, 'document' => '12345678Z'];
        parallelRejectCode(
            fn() => PackBillingConfirmation::begin($scopeA, $tokenA, $invalid),
            'PACK_DECLARED_PAYER_INVALID',
            'XML noncharacter payer cannot begin PACK'
        );
        parallelRejectCode(
            fn() => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing, $invalid),
            'PACK_DECLARED_PAYER_INVALID',
            'XML noncharacter payer cannot confirm PACK'
        );
    }
    foreach (["Pagador\u{200B}mal", "Pagador\u{202E}mal"] as $spoofed) {
        $invalid = ['name' => $spoofed, 'document' => '12345678Z'];
        parallelRejectCode(
            fn() => PackBillingConfirmation::begin($scopeA, $tokenA, $invalid),
            'PACK_DECLARED_PAYER_INVALID',
            'embedded format character cannot begin PACK fiscal confirmation'
        );
        parallelRejectCode(
            fn() => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing, $invalid),
            'PACK_DECLARED_PAYER_INVALID',
            'embedded format character cannot confirm PACK fiscal payer'
        );
    }
    $arrayName = ['name' => ['spoofed'], 'document' => '12345678Z'];
    parallelRejectCode(
        fn () => PackBillingConfirmation::begin($scopeA, $tokenA, $arrayName),
        'PACK_DECLARED_PAYER_INVALID',
        'array-valued payer name cannot begin a checkout'
    );
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing, $arrayName),
        'PACK_DECLARED_PAYER_INVALID',
        'array-valued payer name cannot be confirmed'
    );
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, 'forged', $badFiscal),
        'PACK_BILLING_CONFIRMATION_STALE',
        'bad fiscal data cannot bypass CSRF to yield an editable 422'
    );
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, 'forged', $billing, $badPayer),
        'PACK_BILLING_CONFIRMATION_STALE',
        'bad declared payer cannot bypass CSRF'
    );
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $badFiscal),
        'BILLING_DOCUMENT_OR_EMAIL_INVALID',
        'authorized bad fiscal data can be corrected, session remains valid'
    );
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing, $badPayer),
        'PACK_DECLARED_PAYER_INVALID',
        'authorized malformed payer cannot create a nonce'
    );
    $confirmedA = PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing);
    parallelCheck(isset($confirmedA['nonce']), 'A survives opening unrelated pack B');
    $confirmedB = PackBillingConfirmation::confirm($scopeB, $tokenB, $csrfB, $billing);
    parallelCheck(isset($confirmedB['nonce']), 'B survives confirmation of A');
    parallelCheck(PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $confirmedA['nonce'])['pack_scope']['idpag'] === 940, 'A preserved');
    parallelCheck(PackBillingConfirmation::requireConfirmed($scopeB, $tokenB, $confirmedB['nonce'])['pack_scope']['idpag'] === 941, 'B preserved');
    parallelReject(fn() => PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $confirmedB['nonce']), 'cross-operation nonce');
    parallelReject(fn() => PackBillingConfirmation::requireConfirmed($scopeB, $tokenB, $confirmedA['nonce']), 'reverse cross-operation nonce');

    // UC-128: a failed CSRF-authenticated correction revokes the previous
    // fiscal nonce for A only. A forged CSRF must not revoke either checkout.
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, 'forged', $badFiscal),
        'PACK_BILLING_CONFIRMATION_STALE', 'forged correction cannot revoke A');
    parallelCheck(PackBillingConfirmation::requireConfirmed(
        $scopeA, $tokenA, $confirmedA['nonce'])['pack_scope']['idpag'] === 940,
        'forged correction leaves original A nonce usable');
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $badFiscal),
        'BILLING_DOCUMENT_OR_EMAIL_INVALID', 'authorized correction fails without nonce');
    parallelRejectCode(
        fn () => PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $confirmedA['nonce']),
        'PACK_BILLING_CONFIRMATION_REQUIRED',
        'failed authorized correction revokes previous A fiscal nonce');
    parallelCheck(PackBillingConfirmation::requireConfirmed(
        $scopeB, $tokenB, $confirmedB['nonce'])['pack_scope']['idpag'] === 941,
        'failed A correction cannot revoke distinct PACK B');
    $oldConfirmedA = $confirmedA;
    $confirmedA = PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA, $billing);
    parallelCheck(PackBillingConfirmation::requireConfirmed(
        $scopeA, $tokenA, $confirmedA['nonce'])['pack_scope']['idpag'] === 940,
        'A can confirm fresh fiscal consent after corrected 422');
    parallelRejectCode(
        fn () => PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $oldConfirmedA['nonce']),
        'PACK_BILLING_CONFIRMATION_REQUIRED', 'fresh A consent cannot revive old nonce');

    // Reopening one operation revokes only its previous confirmation.
    $csrfA2 = PackBillingConfirmation::begin($scopeA, $tokenA, $payer);
    parallelReject(fn() => PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $confirmedA['nonce']), 'same operation revoked');
    parallelCheck(PackBillingConfirmation::requireConfirmed($scopeB, $tokenB, $confirmedB['nonce'])['pack_scope']['idpag'] === 941, 'unrelated operation remains valid');
    parallelReject(fn() => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfB, $billing), 'foreign CSRF');
    $confirmedA2 = PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA2, $billing);
    parallelCheck(PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $confirmedA2['nonce'])['pack_scope']['idpag'] === 940, 'same operation can reconfirm');

    // A changed server-derived commercial snapshot never reuses the old consent.
    $changedA = $scopeA;
    $changedA['pack_scope']['snapshot_sha256'] = str_repeat('e', 64);
    parallelReject(fn() => PackBillingConfirmation::requireConfirmed($changedA, $tokenA, $confirmedA2['nonce']), 'different immutable scope');
    parallelCheck(PackBillingConfirmation::requireConfirmed($scopeB, $tokenB, $confirmedB['nonce'])['pack_scope']['idpag'] === 941, 'second pack unaffected by mismatch');

    // A session created by the former single-slot implementation stays readable
    // until its next checkout begins; a new checkout starts the bounded map.
    session_name('PRISMA_BILLING');
    session_start();
    $legacy = $_SESSION['uc015_pack_billing_confirmation_v1']['entries']['idpag:940'];
    $_SESSION['uc015_pack_billing_confirmation_v1'] = $legacy;
    session_write_close();
    parallelCheck(PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $confirmedA2['nonce'])['pack_scope']['idpag'] === 940, 'legacy single-slot confirmation remains readable');
    parallelRejectCode(
        fn () => PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA2, $badFiscal),
        'BILLING_DOCUMENT_OR_EMAIL_INVALID',
        'legacy valid fiscal correction may fail without reviving previous nonce');
    parallelRejectCode(
        fn () => PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $confirmedA2['nonce']),
        'PACK_BILLING_CONFIRMATION_REQUIRED', 'failed legacy correction revokes its old nonce');
    $freshLegacy = PackBillingConfirmation::confirm($scopeA, $tokenA, $csrfA2, $billing);
    parallelCheck(PackBillingConfirmation::requireConfirmed(
        $scopeA, $tokenA, $freshLegacy['nonce'])['pack_scope']['idpag'] === 940,
        'legacy slot permits a new valid confirmation after 422');
    parallelReject(fn() => PackBillingConfirmation::requireConfirmed($scopeB, $tokenB, $confirmedB['nonce']), 'legacy scoped to original pack');
    PackBillingConfirmation::begin($scopeB, $tokenB, $payer);
    parallelReject(fn() => PackBillingConfirmation::requireConfirmed($scopeA, $tokenA, $freshLegacy['nonce']), 'new checkout clears the latest valid legacy confirmation safely');

    // Limit the number of operation slots in a single PHP session.
    $lastScope = null;
    $lastToken = null;
    $lastCsrf = null;
    for ($idpag = 950; $idpag < 963; ++$idpag) {
        $lastScope = parallelScope($idpag);
        $lastToken = PackCheckoutToken::issue($idpag);
        $lastCsrf = PackBillingConfirmation::begin($lastScope, $lastToken, $payer);
    }
    session_name('PRISMA_BILLING');
    session_start();
    $stored = $_SESSION['uc015_pack_billing_confirmation_v1'] ?? null;
    parallelCheck(is_array($stored['entries'] ?? null) && count($stored['entries']) <= 8, 'session has bounded active pack slots');
    session_write_close();
    parallelReject(fn() => PackBillingConfirmation::requireConfirmed($scopeB, $tokenB, $confirmedB['nonce']), 'old slot evicted safely');

    // Even with a valid signed checkout token, a stale PHP session scope
    // cannot be confirmed. The next checkout prunes it without reviving it.
    session_name('PRISMA_BILLING');
    session_start();
    $_SESSION['uc015_pack_billing_confirmation_v1']['entries']['idpag:962']['expires_at'] = time() - 1;
    session_write_close();
    parallelReject(fn() => PackBillingConfirmation::confirm($lastScope, $lastToken, $lastCsrf, $billing), 'expired session cannot confirm');
    PackBillingConfirmation::begin(parallelScope(964), PackCheckoutToken::issue(964), $payer);
    session_name('PRISMA_BILLING');
    session_start();
    $current = $_SESSION['uc015_pack_billing_confirmation_v1']['entries'] ?? [];
    parallelCheck(!isset($current['idpag:962']), 'expired scoped entry pruned');
    session_write_close();

    echo "UC015 PACK session isolation: {$checks}/57 PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($previous === false) putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
    else putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . $previous);
    ob_end_flush();
}
