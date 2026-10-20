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
// UC-101: all native PAY HTTP endpoints loading config/sif.php must reject
// Host/SIF_ENV mismatches before a DB connection or fiscal operation.
// CLI workers, migrations and offline tests have no HTTP Host to validate.
$verifyHttpPayHost = static function (): void {
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
        return;
    }
    require_once dirname(__DIR__) . '/src/Http/PayWebRouter.php';
    $environment = strtolower(trim((string) getenv('SIF_ENV')));
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (!\Prisma\Sif\Http\PayWebRouter::isExpectedPayHost($environment, $host)) {
        // No redirects/cookies or reflection of the supplied Host.
        http_response_code(421);
        exit;
    }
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
    $verifyHttpPayHost();
    return false;
}

// The private INI is not allowed below the PAY DocumentRoot, even through a
// symlink or a different spelling of a path. This checks physical filesystem
// placement; Apache/proxy DocumentRoot still requires independent validation.
$realSecretsFile = realpath($runtimeSecretsFile);
$realPublicRoot = realpath($applicationRoot . '/public');
if ($realSecretsFile === false || $realPublicRoot === false) {
    throw new RuntimeException('SIF_RUNTIME_SECRETS_LOCATION_UNSAFE');
}
$normalizeRuntimePath = static function (string $path): string {
    $normalized = rtrim(str_replace('\\', '/', $path), '/');
    return DIRECTORY_SEPARATOR === '\\' ? strtolower($normalized) : $normalized;
};
$realSecretsPath = $normalizeRuntimePath($realSecretsFile);
$publicPath = $normalizeRuntimePath($realPublicRoot);
if ($realSecretsPath === $publicPath
    || str_starts_with($realSecretsPath . '/', $publicPath . '/')) {
    throw new RuntimeException('SIF_RUNTIME_SECRETS_LOCATION_UNSAFE');
}

if (!is_readable($runtimeSecretsFile)) {
    throw new RuntimeException('Private runtime secrets file is not readable.');
}

$values = parse_ini_file($runtimeSecretsFile, false, INI_SCANNER_RAW);
if (!is_array($values)) {
    throw new RuntimeException('Private runtime secrets file is invalid.');
}

foreach ($values as $name => $value) {
    if (!is_string($name) || preg_match('/^SIF_[A-Z0-9_]+$/D', $name) !== 1) {
        continue;
    }
    if (!is_string($value)) {
        continue;
    }
    putenv($name . '=' . $value);
}

putenv('SIF_RUNTIME_SECRETS_LOADED=1');

$verifyHttpPayHost();
return true;
