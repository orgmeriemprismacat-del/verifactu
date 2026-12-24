<?php

declare(strict_types=1);

/**
 * Load runtime-only SIF values from an INI file outside the repository/webroot.
 *
 * Resolution order:
 * 1. SIF_RUNTIME_SECRETS_FILE, when explicitly configured.
 * 2. Flat PAY: <htdocs>/private/config/runtime-secrets.ini.
 * 3. Nested PAY: <root>/private/config/runtime-secrets.ini.
 * Ambiguous candidates are rejected (fail closed).
 *
 * Missing files are tolerated so local/test environments do not require
 * production secrets. Preflight/worker code remains fail-closed when a
 * required value is absent.
 */
// DEC-DEV-MAIL-REDIRECT-2026-10-26-01: DEV sends real mail only to
// the privately configured test inbox. No generic SMTP opt-in in DEV.
// Other environments and fiscal/payment/AEAT activation gates are unchanged.
$applyDevelopmentMailPolicy = static function (): void {
    if (strtolower(trim((string) getenv('SIF_ENV'))) !== 'development') {
        return;
    }
    putenv('SIF_ENV=development');
    $recipient = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    $valid = $recipient !== '' && strlen($recipient) <= 254
        && filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false
        && preg_match('/[\\x00-\\x1F\\x7F]/', $recipient) !== 1;
    if ($valid) {
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT=' . $recipient);
    }
    // A missing/invalid inbox must never fall back to the student's address.
    putenv('SIF_NOTIFICATION_SMTP_ENABLED=' . ($valid ? '1' : '0'));
};

$explicit = getenv('SIF_RUNTIME_SECRETS_FILE');
$applicationRoot = dirname(__DIR__);
if (is_string($explicit) && trim($explicit) !== '') {
    $runtimeSecretsFile = trim($explicit);
} else {
    $candidates = [
        $applicationRoot . '/private/config/runtime-secrets.ini',
        dirname($applicationRoot) . '/private/config/runtime-secrets.ini',
    ];
    $existing = array_values(array_filter($candidates, 'is_file'));
    if (count($existing) > 1) {
        throw new RuntimeException('Ambiguous private runtime secrets location.');
    }
    $runtimeSecretsFile = $existing[0] ?? $candidates[0];
}

if (!is_file($runtimeSecretsFile)) {
    $applyDevelopmentMailPolicy();
    // Missing files remain supported for local/test and env-only deployments.
    if (!defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')) {
        define('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED', true);
    }
    return false;
}

if (!is_readable($runtimeSecretsFile)) {
    throw new RuntimeException('Private runtime secrets file is not readable.');
}

$values = parse_ini_file($runtimeSecretsFile, false, INI_SCANNER_RAW);
if (!is_array($values)) {
    throw new RuntimeException('Private runtime secrets file is invalid.');
}

// In PAY the private INI is shared by SIF and the legacy browser checkout.
// Accept project-owned non-SIF namespaces, but never arbitrary environment keys
// (PATH, PHP_INI_SCAN_DIR, etc.), WEB_DB credentials or unknown REDSYS_* keys.
$payRedsysAllowed = [
    'REDSYS_MERCHANT_CODE' => true,
    'REDSYS_MERCHANT_KEY' => true,
    'REDSYS_TERMINAL' => true,
    'REDSYS_GATEWAY_URL' => true,
];
// GROUPED_PAYMENT_*: pack/group legacy-token compatibility.
// WEB_* (except WEB_DB_*): checkout/discount configuration, e.g. UC020B.
// PRISMA_CAMPUS_*: campus origin checks.
// UCnnn_*: use-case-specific switches, role lists and HMAC secrets (UC091/107).
$payAuxiliaryNamePattern =
    '/^(?:(?:GROUPED_PAYMENT_|WEB_|PRISMA_CAMPUS_)[A-Z0-9_]+|UC[0-9]{3}[A-Z]?_[A-Z0-9_]+)$/D';

foreach ($values as $name => $value) {
    if (!is_string($name)) {
        continue;
    }
    $sifName = preg_match('/^SIF_[A-Z0-9_]+$/D', $name) === 1;
    $auxiliaryName = preg_match($payAuxiliaryNamePattern, $name) === 1
        && preg_match('/^WEB_(?:DB_|RUNTIME_SECRETS_LOADED$)/D', $name) !== 1;
    if (!$sifName && !isset($payRedsysAllowed[$name]) && !$auxiliaryName) {
        continue;
    }
    if (!is_string($value)) {
        continue;
    }
    // Do not allow an INI value to inject additional environment settings.
    if (str_contains($value, "\0") || str_contains($value, "\n") || str_contains($value, "\r")) {
        throw new RuntimeException('Private runtime secrets file contains invalid value.');
    }
    putenv($name . '=' . $value);
}

$applyDevelopmentMailPolicy();
putenv('SIF_RUNTIME_SECRETS_LOADED=1');
if (!defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')) {
    define('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED', true);
}

return true;
