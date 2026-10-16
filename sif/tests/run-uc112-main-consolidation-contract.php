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
$report = static function (string $name, bool $ok, string $detail) use (&$results): void {
    $results[] = $ok;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ': ' . $detail . PHP_EOL;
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

$retirement = $read('src/Service/VerifiedIntentRetirementService.php');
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

$passed = count(array_filter($results));
$failed = count($results) - $passed;
echo "UC-112 static contract: {$passed} PASS / {$failed} FAIL; no I/O mutations." . PHP_EOL;
exit($failed === 0 ? 0 : 1);
