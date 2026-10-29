<?php
declare(strict_types=1);

/**
 * UC-051 selective PAY release contract. Read-only: no build, network, SQL
 * or deployment. The shared manifest belongs to the release front; do not
 * edit it from this UC branch.
 */
$root = dirname(__DIR__);
$manifestFile = $root . '/config/pay-domain-deployment.json';
$required = [
    'public/api/redsys/callback.php',
    'public/api/redsys/intents/create.php',
    'src/Service/RedsysSignedCallbackReviewService.php',
    'src/Service/RedsysGenericIntentSourceGuard.php',
];
if (!is_file($manifestFile)) {
    fwrite(STDERR, "FAIL UC-051 PAY release: manifest unavailable\n");
    exit(1);
}
try {
    $manifest = json_decode((string) file_get_contents($manifestFile), true, 512, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, "FAIL UC-051 PAY release: manifest is not valid JSON\n");
    exit(1);
}
$declared = $manifest['sifFiles'] ?? null;
if (!is_array($declared) || array_filter($declared, 'is_string') !== $declared
    || count(array_unique($declared)) !== count($declared)) {
    fwrite(STDERR, "FAIL UC-051 PAY release: sifFiles missing/invalid/duplicated\n");
    exit(1);
}
$missing = [];
foreach ($required as $file) {
    if (!is_file($root . '/' . $file)) {
        $missing[] = 'missing source: ' . $file;
    } elseif (!in_array($file, $declared, true)) {
        $missing[] = 'missing manifest: ' . $file;
    }
}
if ($missing !== []) {
    foreach ($missing as $message) fwrite(STDERR, "FAIL UC-051 PAY release: {$message}\n");
    exit(1);
}
echo "PASS UC-051 PAY release: 4/4 required callback and source-guard paths present in source and manifest\n";
