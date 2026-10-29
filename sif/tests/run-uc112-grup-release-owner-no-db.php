<?php
declare(strict_types=1);

/**
 * UC-112 owner regression: verify GRUP checkout wiring and PAY packaging.
 * Does not connect to MySQL, create an intent or run an administrator CLI.
 * A pass means source/manifest contract only, never environment GO.
 */
$root = dirname(__DIR__);
$ok = $failed = 0;
$check = static function (string $label, bool $pass) use (&$ok, &$failed): void {
    echo ($pass ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $pass ? ++$ok : ++$failed;
};
$php = @file_get_contents($root . '/src/Service/RedsysGroupPaymentIntentService.php');
try {
    if (!is_string($php)) throw new RuntimeException('GRUP source unreadable');
    token_get_all($php, TOKEN_PARSE);
    $check('GRUP complete PHP source parses', true);
} catch (Throwable $error) { $check('GRUP complete PHP source parses', false); }
$check('GRUP excludes only verified retired receipts, not arbitrary CANCELLED attempts',
    is_string($php) && preg_match(
        '~->findUnnotifiedBySource\(\s*\$sifDb\s*,\s*["\x27]GRUP["\x27]\s*,\s*\$eventSourceId\s*,\s*true\b~s',
        $php
    ) === 1
);
$json = @file_get_contents($root . '/config/pay-domain-deployment.json');
try {
    if (!is_string($json)) throw new RuntimeException('Manifest missing');
    $manifest = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($manifest['sifFiles'] ?? null)) throw new RuntimeException('No sifFiles');
    $files = $manifest['sifFiles'];
    $check('PAY release JSON parses and declares SIF files', true);
    $check('PAY SIF release has no duplicate destinations', count($files) === count(array_unique($files)));
    $required = [
        'src/Service/VerifiedIntentRetirementService.php',
        'src/Service/VerifiedCourseIntentRetirementService.php',
        'src/Service/VerifiedSharedIntentRetirementService.php',
        'src/Service/VerifiedSharedIntentRetirementPolicy.php',
        'scripts/lib/verified-intent-retirement-cli.php',
        'scripts/retire-verified-course-intent.php',
        'scripts/retire-verified-shared-intent.php',
        'database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql',
        'src/Service/RedsysWorkerResultClassifier.php',
        'src/Service/SharedReceiptFiscalDocumentReader.php',
        'src/Service/SharedReceiptFiscalDocuments.php',
        'src/Service/SharedSingleRecipientWorkerBoundary.php',
        'src/Service/WebInvoiceRelationOutbox.php',
        'src/Service/WebInvoiceRelationWriter.php',
        'database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql',
    ];
    foreach ($required as $path) {
        $check('PAY release includes ' . $path, in_array($path, $files, true));
    }
} catch (Throwable $error) {
    $check('PAY release JSON parses and declares SIF files', false);
}
echo "UC-112 GRUP/release owner contracts: {$ok} PASS / {$failed} FAIL; no side effects." . PHP_EOL;
exit($failed === 0 && $ok > 0 ? 0 : 1);
