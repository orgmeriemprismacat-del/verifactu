<?php

declare(strict_types=1);

/**
 * UC-111 preflight redaction contract. Safe: no DB, HTTP, secrets or mail.
 * Run: php sif/tests/run-uc111-preflight-error-pure.php
 */
require_once dirname(__DIR__) . '/src/Service/NovicePromotionPreflightError.php';

use Prisma\Sif\Service\NovicePromotionPreflightError;

$source = @file_get_contents(dirname(__DIR__) . '/scripts/preflight-novice-promotion.php');
$syntheticSecret = 'db-password=SHOULD_NEVER_LEAK_111';
$diagnostics = json_encode([
    'errors' => [
        'sif_database' => NovicePromotionPreflightError::publicCode('sif_database'),
        'legacy_database' => NovicePromotionPreflightError::publicCode('legacy_database'),
        'other' => NovicePromotionPreflightError::publicCode($syntheticSecret),
    ],
], JSON_THROW_ON_ERROR);

$checks = [
    'SIF DB failure has a stable code' => NovicePromotionPreflightError::publicCode('sif_database')
        === 'UC111_SIF_DATABASE_PREFLIGHT_FAILED',
    'WEB DB failure has a stable code' => NovicePromotionPreflightError::publicCode('legacy_database')
        === 'UC111_LEGACY_DATABASE_PREFLIGHT_FAILED',
    'unexpected scope is generic' => NovicePromotionPreflightError::publicCode($syntheticSecret)
        === 'UC111_PREFLIGHT_FAILED',
    'private exception detail is not emitted' => !str_contains($diagnostics, $syntheticSecret),
    'preflight source is present' => is_string($source) && $source !== '',
    'SIF catch uses redacted policy' => is_string($source)
        && str_contains($source, "\$errors['sif_database'] = NovicePromotionPreflightError::publicCode('sif_database');"),
    'WEB catch uses redacted policy' => is_string($source)
        && str_contains($source, "\$errors['legacy_database'] = NovicePromotionPreflightError::publicCode('legacy_database');"),
    'no exception getMessage in preflight JSON' => is_string($source)
        && !str_contains($source, 'getMessage('),
    'preflight still exposes check results' => is_string($source)
        && str_contains($source, "\$result['errors'] = \$errors;"),
];

$passed = 0;
$failed = 0;
foreach ($checks as $name => $success) {
    echo ($success ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $success ? $passed++ : $failed++;
}
echo "UC111 preflight redaction: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed > 0 ? 1 : 0);
