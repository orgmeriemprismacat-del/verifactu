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
    return false;
}

if (!is_readable($runtimeSecretsFile)) {
    throw new RuntimeException('Private runtime secrets file is not readable.');
}

$values = parse_ini_file($runtimeSecretsFile, false, INI_SCANNER_RAW);
if (!is_array($values)) {
    throw new RuntimeException('Private runtime secrets file is invalid.');
}

// Accept only the private checkout's explicit non-SIF keys and preserve
// existing process configuration for them.
$checkoutKeys = [
    'WEB_DB_HOST', 'WEB_DB_NAME', 'WEB_DB_USER', 'WEB_DB_PASSWORD', 'WEB_DB_PORT',
    'UC014_COURSE_CHECKOUT_HMAC_SECRET',
];
foreach ($values as $name => $value) {
    if (!is_string($name) || !is_string($value)) {
        continue;
    }
    if (preg_match('/^SIF_[A-Z0-9_]+$/D', $name) === 1
        || (in_array($name, $checkoutKeys, true) && getenv($name) === false)) {
        putenv($name . '=' . $value);
    }
}

$applyDevelopmentMailPolicy();
putenv('SIF_RUNTIME_SECRETS_LOADED=1');

return true;
