<?php
declare(strict_types=1);

/**
 * Regression for the direct recipient API preflight on PAY-DEV.
 * Uses only a synthetic private INI file: no DB, network or real credentials.
 */
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RecipientScopedPaymentRuntimePolicy;

$endpoint = file_get_contents(dirname(__DIR__) . '/src/Http/RecipientScopedCheckoutEndpoint.php');
$api = file_get_contents(dirname(__DIR__) . '/public/api/redsys/recipient-scope.php');
if (!is_string($endpoint) || !is_string($api)
    || !str_contains($api, "RecipientScopedCheckoutEndpoint::run('scope')")) {
    throw new RuntimeException('UC088 direct API wiring unavailable');
}

// This API bypasses pay-web.php. Verify the private loader is evaluated
// before the flag, and that OFF still prevents opening a SIF connection.
$steps = [
    "require_once dirname(__DIR__, 2) . '/config/load-runtime-secrets.php';",
    '$policy->assertEnabled();',
    "$config = require dirname(__DIR__, 2) . '/config/sif.php';",
    '$db = ConnectionFactory::make($config);',
];
$positions = [];
foreach ($steps as $step) {
    $position = strpos($endpoint, $step);
    if ($position === false) {
        throw new RuntimeException('UC088 API runtime bootstrap step missing');
    }
    $positions[] = $position;
}
if ($positions !== array_values(array_unique($positions))
    || $positions !== array_values(array_sort_for_uc088($positions))) {
    throw new RuntimeException('UC088 SIF runtime loaded too late for feature guard');
}

function array_sort_for_uc088(array $numbers): array
{
    sort($numbers, SORT_NUMERIC);
    return $numbers;
}

$previous = [];
$variables = [
    'SIF_RUNTIME_SECRETS_FILE',
    'SIF_ENV',
    'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED',
    'SIF_RUNTIME_SECRETS_LOADED',
    'SIF_NOTIFICATION_SMTP_ENABLED',
];
foreach ($variables as $variable) {
    $previous[$variable] = getenv($variable);
}

$fixture = tempnam(sys_get_temp_dir(), 'uc088-runtime-');
if (!is_string($fixture)) {
    throw new RuntimeException('UC088 synthetic runtime file unavailable');
}
try {
    $ini = "SIF_ENV=development\nSIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1\n";
    if (file_put_contents($fixture, $ini, LOCK_EX) !== strlen($ini)) {
        throw new RuntimeException('UC088 synthetic runtime file could not be written');
    }
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $fixture);
    putenv('SIF_ENV');
    putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED');

    $policy = new RecipientScopedPaymentRuntimePolicy();
    if ($policy->enabled()) {
        throw new RuntimeException('UC088 gate accepted a missing runtime flag');
    }

    // This is the canonical project loader, exactly as used by sif.php.
    require dirname(__DIR__) . '/config/load-runtime-secrets.php';
    if (!$policy->enabled()) {
        throw new RuntimeException('UC088 private INI flag was not loaded');
    }
    $policy->assertEnabled();

    putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=0');
    if ($policy->enabled()) {
        throw new RuntimeException('UC088 disabled flag was accepted');
    }
    try {
        $policy->assertEnabled();
        throw new RuntimeException('UC088 disabled flag did not fail closed');
    } catch (SifException $error) {
        if ($error->getCode() !== 409) {
            throw new RuntimeException('UC088 disabled flag lost its 409 contract');
        }
    }

    putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1');
    foreach (['preproduction', 'production'] as $environment) {
        putenv('SIF_ENV=' . $environment);
        if ($policy->enabled()) {
            throw new RuntimeException('UC088 enabled outside DEV/TEST');
        }
    }
    putenv('SIF_ENV=development');
    if (!$policy->enabled()) {
        throw new RuntimeException('UC088 DEV flag did not recover');
    }
} finally {
    foreach ($previous as $name => $value) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
    unlink($fixture);
}

echo "UC088 direct recipient API private runtime bootstrap: PASS (no DB/network)\n";
