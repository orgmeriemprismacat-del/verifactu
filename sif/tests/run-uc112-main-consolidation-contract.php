<?php

declare(strict_types=1);

/**
 * Read-only UC-112 integration contract probe.
 *
 * Run from repository root:
 *   php sif/tests/run-uc112-main-consolidation-contract.php
 *
 * This is a *static wiring/release* check, NOT a MySQL, Redsys, bank, fiscal,
 * E2E or deployment test. Expected FAILs document other PR owners' pending
 * changes. Keep it out of blocking CI until those owners reconcile main.
 */
$sifRoot = dirname(__DIR__);
$results = [];
$records = [];
$jsonMode = in_array('--json', $argv ?? [], true);
$report = static function (string $name, bool $ok, string $detail) use (&$results, &$records, $jsonMode): void {
    $results[] = $ok;
    $records[] = ['name' => $name, 'status' => $ok ? 'PASS' : 'FAIL', 'detail' => $detail];
    if (!$jsonMode) {
        echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ': ' . $detail . PHP_EOL;
    }
};

$read = static function (string $relative) use ($sifRoot): ?string {
    $content = @file_get_contents($sifRoot . '/' . $relative);
    return is_string($content) ? $content : null;
};

$rawManifest = $read('config/pay-domain-deployment.json');
$manifest = $rawManifest !== null ? json_decode($rawManifest, true) : null;
$sifFiles = is_array($manifest) && isset($manifest['sifFiles'])
    && is_array($manifest['sifFiles']) ? $manifest['sifFiles'] : [];
$report('PAY manifest parses and has sifFiles',
    is_array($manifest) && isset($manifest['sifFiles']) && is_array($manifest['sifFiles']),
    'sif/config/pay-domain-deployment.json');

$report('PAY manifest has no duplicate sifFiles',
    count($sifFiles) === count(array_unique($sifFiles)),
    'duplicate package paths must not silently mask a missing dependency');

// The additive migration must be *packaged*, not executed by this script.
$needed = [
    'src/Service/VerifiedIntentRetirementService.php',
    'src/Service/VerifiedCourseIntentRetirementService.php',
    'src/Service/VerifiedSharedIntentRetirementService.php',
    'src/Service/VerifiedSharedIntentRetirementPolicy.php',
    'scripts/lib/verified-intent-retirement-cli.php',
    'scripts/retire-verified-course-intent.php',
    'scripts/retire-verified-shared-intent.php',
    'database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql',
];
foreach ($needed as $relative) {
    $report('PAY package ' . $relative,
        is_file($sifRoot . '/' . $relative) && in_array($relative, $sifFiles, true),
        'file exists AND declared in sifFiles');
}

$group = $read('src/Service/RedsysGroupPaymentIntentService.php');
$groupOptIn = '~->findUnnotifiedBySource\(\s*\$sifDb\s*,\s*[' . "'" . '"]GRUP[' . "'" . '"]\s*,\s*\$eventSourceId\s*,\s*true\b~s';
$report('GRUP new intent excludes only verified retired attempts',
    $group !== null && preg_match($groupOptIn, $group) === 1,
    'owned by PR #852 / integration PR #976; requires the opt-in fourth argument');

$pack = $read('src/Service/RedsysPackPaymentIntentService.php');
$packOptIn = '~->findUnnotifiedBySource\(\s*\$db\s*,\s*[' . "'" . '"]PACK[' . "'" . '"]\s*,\s*\(string\)\s*\$packId\s*,\s*true\s*,\s*\$idpag\s*,\s*true\b~s';
$report('PACK fractions exclude only verified retired attempts',
    $pack !== null && preg_match($packOptIn, $pack) === 1,
    'owned by PR #856; requires recipient scope, exclusion and FOR UPDATE');

$repo = $read('src/Repository/RedsysPaymentIntentRepository.php');
$report('Repository excludes with durable bank evidence',
    $repo !== null && str_contains($repo, 'redsys_verified_intent_retirement')
        && str_contains($repo, 'excludeVerifiedRetired')
        && str_contains($repo, 'NOT EXISTS'),
    'structural guard only; MySQL consistency remains untested');

$status = $read('src/Service/RedsysCoursePaymentStatusService.php');
$report('Status reader checks signed callback evidence',
    $status !== null && str_contains($status, 'signedEvidenceRequiresReview')
        && str_contains($status, 'redsys_signed_callback_evidence'),
    'structural guard only; no actual bank response or worker executed');

$retirementCli = $read('scripts/lib/verified-intent-retirement-cli.php');
$report('Private retirement CLI refuses non-DEV/TEST environments',
    $retirementCli !== null
        && str_contains($retirementCli, "PHP_SAPI !== 'cli'")
        && str_contains($retirementCli, "getenv('SIF_ENV')")
        && str_contains($retirementCli, "'development', 'dev', 'test', 'testing'"),
    'static only; runtime environment and private evidence custody not exercised');

$retirement = $read('src/Service/VerifiedIntentRetirementService.php');
$report('Retirement requires final unpaid bank proof and an evidence digest',
    $retirement !== null
        && str_contains($retirement, "bank_verified_unpaid")
        && str_contains($retirement, "bank_final_closed")
        && str_contains($retirement, "evidence_sha256")
        && str_contains($retirement, "verified_at"),
    'static proof gate only; bank verification is performed outside this check');
$lockedTermsMatch = $retirement !== null;
foreach (['SNAPSHOT_JSON', 'EXPECTED_AMOUNT', 'CURRENCY', 'TERMINAL', 'EXPIRES_AT'] as $field) {
    $predicate = "(\$intent['{$field}'] ?? null) !== (\$initial['{$field}'] ?? null)";
    if ($retirement === null || !str_contains($retirement, $predicate)) {
        $lockedTermsMatch = false;
    }
}
$report('Locked bank retirement rechecks all five immutable intent terms',
    $lockedTermsMatch,
    'owner #976 has the hardened reread; main must reject any frozen term drift before writes');

$report('Retirement checks for late signed/bank evidence before idempotent replay',
    $retirement !== null
        && ($journalPos = strpos($retirement, 'redsys_signed_callback_evidence')) !== false
        && ($replayPos = strpos($retirement, '$saved = $db->prepare')) !== false
        && $journalPos < $replayPos
        && ($journalGuard = strpos($retirement, '$check->fetchColumn() !== false')) !== false
        && $journalGuard < $replayPos
        && ($claimGuard = strpos($retirement, '$claim->fetchColumn() !== false')) !== false
        && $claimGuard < $replayPos
        && ($queueGuard = strpos($retirement, '$queued->fetchColumn() !== false')) !== false
        && $queueGuard < $replayPos
        && str_contains($retirement, 'payment_external_receipt_claim')
        && str_contains($retirement, 'redsys_callback_queue'),
    'owner #976 checks late callback, charge/claim and queue before replay result');

$ledgerFields = ['DS_ORDER', 'UUID_OPERATION', 'IDPAG', 'SOURCE_TYPE', 'SOURCE_ID'];
$ledgerMatches = $retirement !== null;
foreach ($ledgerFields as $name) {
    if ($retirement === null || !str_contains($retirement, "\$retired['{$name}']")) {
        $ledgerMatches = false;
    }
}
$report('Retirement replay validates full immutable ledger identity',
    $ledgerMatches, 'owner #976 compares all five ledger scope keys before returning success');

$report('GRUP reuse accepts only historical NULL and literal bank DS_ORDER',
    $group !== null && str_contains($group, "array_key_exists('EXPIRES_AT', \$intent)")
        && str_contains($group, '$expiresAt !== null')
        && str_contains($group, "/^[0-9]{4}[A-Za-z0-9]{0,8}$/D"),
    'owner #976 rejects missing/blank expiry and invalid merchant order');

$report('PACK reuse accepts only historical NULL and literal bank DS_ORDER',
    $pack !== null && str_contains($pack, "array_key_exists('EXPIRES_AT', \$intent)")
        && str_contains($pack, '$expiresAt !== null')
        && str_contains($pack, "/^[0-9]{4}[A-Za-z0-9]{0,8}$/D"),
    'owner #856 rejects missing/blank expiry and invalid merchant order');

$generic = $read('src/Service/RedsysPaymentIntentService.php');
$report('Generic reuse distinguishes explicit invalid deadline from SQL NULL',
    $generic !== null
        && str_contains($generic, "array_key_exists('EXPIRES_AT', \$existing)")
        && str_contains($generic, '$raw === null'),
    'owner #852 only treats historical SQL NULL as lacking an expiry');

$passed = count(array_filter($results));
$failed = count($results) - $passed;
if ($jsonMode) {
    echo json_encode([
        'scope' => 'read_only_static_source_contract',
        'passed' => $passed,
        'failed' => $failed,
        'checks' => $records,
        'environment_or_bank_test' => false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} else {
    echo "UC-112 static contract: {$passed} PASS / {$failed} FAIL; no I/O mutations." . PHP_EOL;
}
exit($failed === 0 ? 0 : 1);
