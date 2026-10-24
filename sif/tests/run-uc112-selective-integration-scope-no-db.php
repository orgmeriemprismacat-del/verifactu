<?php
declare(strict_types=1);

/**
 * UC-112 additive integration gate. Pure filesystem/source checks.
 *
 * This is not proof of a real bank closure, payment, MySQL row-lock order,
 * migration, DEV/PRE availability or release deployment.
 */
$root = dirname(__DIR__);
$read = static function (string $file) use ($root): string {
    $data = @file_get_contents($root . '/' . $file);
    if (!is_string($data)) {
        throw new RuntimeException('Missing reviewed source: ' . $file);
    }
    return $data;
};
/**
 * F-03: the merged guard REVOKES old CURS/GRUP checkout after a committed
 * school takeover. Its mere presence does not enable the F-03 fiscal path.
 * The signed generic endpoint must still reject both CURS and GRUP.
 */
function uc112F03OriginalLinkGuarded(
    string $generic,
    string $schoolGuard,
    string $genericSourceGuard,
    string $endpoint
): bool {
    return str_contains($generic, 'new GroupSchoolPayerTakeoverGuard()')
        && str_contains($generic, 'assertOriginalIndividualCheckoutAllowed(')
        && str_contains($generic, 'assertOriginalGroupCheckoutAllowed(')
        && str_contains($schoolGuard, 'group_school_payer_assumption')
        && str_contains($schoolGuard, "'COMMITTED'")
        && str_contains($schoolGuard, 'assertOriginalIndividualCheckoutAllowed(')
        && str_contains($schoolGuard, 'assertOriginalGroupCheckoutAllowed(')
        && str_contains(
            $genericSourceGuard,
            "private const GENERIC_SOURCES = ['PACK', 'WITHDRAWN_COURSE_DEBT'];"
        )
        && str_contains($endpoint, 'new RedsysGenericIntentSourceGuard()')
        && str_contains($endpoint, 'assertAllowed($sourceType)');
}

// This pure regression is runnable even when the full PAY source tree is
// unavailable. It tests the gate itself, not any database or bank.
if (in_array('--self-test-f03-boundary', $argv ?? [], true)) {
    $generic = 'new GroupSchoolPayerTakeoverGuard() '
        . 'assertOriginalIndividualCheckoutAllowed( assertOriginalGroupCheckoutAllowed(';
    $school = "group_school_payer_assumption 'COMMITTED' "
        . 'assertOriginalIndividualCheckoutAllowed( assertOriginalGroupCheckoutAllowed(';
    $sources = "private const GENERIC_SOURCES = ['PACK', 'WITHDRAWN_COURSE_DEBT'];";
    $endpoint = 'new RedsysGenericIntentSourceGuard() assertAllowed($sourceType)';
    $cases = [
        ['revocation guarded and generic channel bounded', true, $generic, $school, $sources, $endpoint],
        ['missing original individual guard', false, str_replace('assertOriginalIndividualCheckoutAllowed(', '', $generic), $school, $sources, $endpoint],
        ['missing original GRUP guard', false, str_replace('assertOriginalGroupCheckoutAllowed(', '', $generic), $school, $sources, $endpoint],
        ['missing committed-ledger enforcement', false, $generic, str_replace("'COMMITTED'", '', $school), $sources, $endpoint],
        ['generic endpoint exposes CURS/GRUP', false, $generic, $school, str_replace("'PACK', 'WITHDRAWN_COURSE_DEBT'", "'PACK', 'CURS', 'GRUP'", $sources), $endpoint],
        ['generic endpoint lacks the source boundary', false, $generic, $school, $sources, 'assertAllowed($sourceType)'],
    ];
    $errors = 0;
    foreach ($cases as [$label, $expected, $g, $s, $allowed, $e]) {
        $actual = uc112F03OriginalLinkGuarded($g, $s, $allowed, $e);
        if ($actual !== $expected) {
            ++$errors;
            fwrite(STDERR, '[FAIL] ' . $label . PHP_EOL);
        } else {
            echo '[PASS] ' . $label . PHP_EOL;
        }
    }
    exit($errors === 0 ? 0 : 1);
}

$passed = 0; $failed = 0;
$check = static function (string $label, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? ++$passed : ++$failed;
};

try {
    $group = $read('src/Service/RedsysGroupPaymentIntentService.php');
    $pack = $read('src/Service/RedsysPackPaymentIntentService.php');
    $generic = $read('src/Service/RedsysPaymentIntentService.php');
    $retirement = $read('src/Service/VerifiedIntentRetirementService.php');
    $endpoint = $read('public/api/redsys/intents/create.php');
    $manifest = json_decode(
        $read('config/pay-domain-deployment.json'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    $check('Four production recovery services readable', true);
    // #1151 merged the F-03 REVOKED-LINK guard into main, not a generic
    // fiscal checkout permission. The old "must be absent" assertion became
    // obsolete: require the restrictive guard AND signed source allowlist.
    $schoolGuard = $read('src/Service/GroupSchoolPayerTakeoverGuard.php');
    $genericSources = $read('src/Service/RedsysGenericIntentSourceGuard.php');
    $check('F-03 original links revoked, generic CURS/GRUP remains forbidden',
        uc112F03OriginalLinkGuarded(
            $generic, $schoolGuard, $genericSources, $endpoint
        ));
    $check('F-01 multi-recipient fiscal implementation NOT imported into PACK',
        !str_contains($pack, 'confirmed_pack_recipients')
        && !str_contains($pack, 'billing_by_inscription')
        && !str_contains($pack, 'recipient_by_inscription'));

    $check('Already-merged generic source boundary remains in signed API',
        str_contains($endpoint, 'new RedsysGenericIntentSourceGuard()')
        && str_contains($endpoint, 'assertAllowed($sourceType)'));

    $groupLookup = strpos($group, '$this->intentRecords->findUnnotifiedBySource(');
    $groupGuard = strpos($group, '$this->assertNoBankEvidenceForReuse($sifDb, $unnotified[0])');
    $groupReuse = strpos($group, '$result = $this->reuseIntent(');
    $check('GRUP exact IDPAG and locking read before bank retry',
        $groupLookup !== false && $groupGuard !== false && $groupReuse !== false
        && $groupLookup < $groupGuard && $groupGuard < $groupReuse
        && str_contains($group, '$idpag, // Scope the query to the exact payer obligation.')
        && str_contains($group, 'true // Lock the pending rows'));

    $packLookup = strpos($pack, '$this->intentRecords->findUnnotifiedBySource(');
    $packGuard = strpos($pack, '$this->assertNoBankEvidenceForReuse($db, $intent);');
    $packReuse = strpos($pack, "'idempotency_reused' => true", (int) $packGuard);
    $check('PACK excludes only verified retirements with IDPAG and locked rows',
        $packLookup !== false
        && str_contains($pack, "'PACK', (string) \$packId, true, \$idpag, true"));
    $check('PACK bank evidence guards the return contract',
        $packGuard !== false && $packReuse !== false && $packGuard < $packReuse
        && str_contains($pack, 'findByDsOrder($db, $dsOrder, true)'));

    $check('Both generic replay paths use the same locked gate',
        str_contains($generic, 'reuseExistingIntent($db, $intent, $responseContract);')
        && str_contains($generic, 'reuseExistingIntent($db, $intent, $responseContract, $exception);')
        && str_contains($generic, "findByDsOrder(\$db, \$expected['ds_order'], true)"));

    foreach (['GROUP' => $group, 'PACK' => $pack, 'GENERIC' => $generic] as $label => $source) {
        $check($label . ' guards signed journal before bank reuse',
            str_contains($source, 'redsys_signed_callback_evidence')
            && str_contains($source, 'payment_transaction')
            && str_contains($source, 'payment_external_receipt_claim')
            && str_contains($source, 'redsys_callback_queue')
            && str_contains($source, 'FOR UPDATE'));
    }
    $check('Generic also blocks legacy notifications', str_contains($generic, 'redsys_notifications'));
    $check('GROUP also blocks legacy notifications', str_contains($group, 'redsys_notifications'));
    $check('PACK locks legacy notification before evidence reread',
        str_contains($pack, 'findByDsOrder($db, $dsOrder, true)'));

    foreach (['GROUP' => $group, 'PACK' => $pack, 'GENERIC' => $generic] as $label => $source) {
        $check($label . ' permits ONLY historical SQL NULL for absent TTL',
            str_contains($source, "array_key_exists('EXPIRES_AT'")
            && str_contains($source, "=== null") || (
                $label !== 'GENERIC'
                && str_contains($source, '$expiresAt !== null')
                && str_contains($source, "array_key_exists('EXPIRES_AT'")
            ));
        $check($label . ' rejects non-literal bank order',
            str_contains($source, '/^[0-9]{4}[A-Za-z0-9]{0,8}$/D'));
    }

    foreach (['SNAPSHOT_JSON', 'EXPECTED_AMOUNT', 'CURRENCY', 'TERMINAL', 'EXPIRES_AT'] as $key) {
        $check('Retirement rechecks immutable ' . $key,
            str_contains($retirement, "(\$intent['{$key}'] ?? null) !== (\$initial['{$key}'] ?? null)"));
    }
    $check('Retirement replay guards late bank journal before ledger idempotency',
        ($journal = strpos($retirement, 'redsys_signed_callback_evidence')) !== false
        && ($ledger = strpos($retirement, '$saved = $db->prepare')) !== false
        && $journal < $ledger);

    $files = $manifest['sifFiles'] ?? [];
    $check('PAY SIF manifest is a non-duplicated array',
        is_array($files) && count($files) === count(array_unique($files)));
    $check('PAY carries 4 already-integrated fiscal helper dependencies',
        count(array_intersect($files, [
            'src/Aeat/AeatRecipientCountryCatalog.php',
            'src/Service/FiscalRecipientIdentificationBoundary.php',
            'src/Service/FiscalTextXmlGuard.php',
            'src/Service/SpanishNifControlDiagnostic.php',
        ])) === 4);
    $absent = [];
    foreach ($files as $p) {
        if (!is_string($p) || !is_file($root . '/' . $p)) $absent[] = $p;
    }
    $check('All SIF manifest sources physically exist', $absent === []);
} catch (Throwable $e) {
    $check('UC-112 selective source inventory loaded', false);
    fwrite(STDERR, $e::class . ': ' . $e->getMessage() . PHP_EOL);
}

echo "UC-112 selective integration: {$passed} PASS / {$failed} FAIL; no DB/bank/network" . PHP_EOL;
exit($failed === 0 && $passed === 29 ? 0 : 1);
