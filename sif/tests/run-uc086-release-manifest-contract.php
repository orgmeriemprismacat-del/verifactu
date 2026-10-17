<?php

declare(strict_types=1);

// Read-only release gate; by default inspects this repository's sif/ folder.
if (PHP_SAPI !== 'cli' || $argc > 2) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc086-release-manifest-contract.php [sif-directory]\n");
    exit(2);
}
$root = $argv[1] ?? dirname(__DIR__);
$manifest = $root . '/config/pay-domain-deployment.json';
$required = [
    'src/Service/RedsysWorkerPaymentAuditTrail.php',
    'src/Exception/CommitOutcomeUnknownException.php',
    'src/Repository/PaymentActionHistoryRepository.php',
    'src/Service/PaymentActionHistoryService.php',
    'public/api/payments/audit.php',
];
$raw = @file_get_contents($manifest);
if ($raw === false) {
    fwrite(STDERR, "[FAIL] UC086 release manifest unreadable\n");
    exit(1);
}
try {
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    fwrite(STDERR, "[FAIL] UC086 release manifest is not valid JSON\n");
    exit(1);
}
$files = is_array($data) ? ($data['sifFiles'] ?? null) : null;
if (!is_array($files) || !array_is_list($files)) {
    fwrite(STDERR, "[FAIL] UC086 release manifest sifFiles list missing\n");
    exit(1);
}
$pass = $fail = 0;
foreach ($required as $path) {
    $present = is_file($root . '/' . $path);
    $declared = in_array($path, $files, true);
    if ($present && $declared) {
        echo "[PASS] $path\n";
        $pass++;
    } else {
        echo "[FAIL] $path: ".($present ? '' : 'source missing ').($declared ? '' : 'manifest omission')."\n";
        $fail++;
    }
}
echo "UC086 release contract: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
