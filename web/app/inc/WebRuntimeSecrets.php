<?php
declare(strict_types=1);

/**
 * Load WEB host configuration from htdocs/private/config/runtime-secrets.ini.
 * Never invoked by the flat PAY checkout: its SIF runtime has its own loader.
 * The file is not versioned or served by Apache. No secrets are logged.
 */
final class WebRuntimeSecrets
{
    private static bool $attempted = false;

    public static function load(string $webRoot): bool
    {
        if (self::$attempted) {
            return getenv('WEB_RUNTIME_SECRETS_LOADED') === '1';
        }
        self::$attempted = true;
        $root = realpath($webRoot);
        if ($root === false || !is_dir($root . '/public')) {
            return false;
        }
        $candidate = $root . '/private/config/runtime-secrets.ini';
        if (!is_file($candidate)) {
            // External PHP/FPM variables remain supported on all environments.
            return false;
        }
        $private = realpath($root . '/private');
        $public = realpath($root . '/public');
        $source = realpath($candidate);
        if ($private === false || $public === false || $source === false
            || !str_starts_with($private, $root . DIRECTORY_SEPARATOR)
            || !str_starts_with($source, $private . DIRECTORY_SEPARATOR)
            || $private === $public || str_starts_with($private, $public . DIRECTORY_SEPARATOR)
            || str_starts_with($source, $public . DIRECTORY_SEPARATOR)
            || !is_readable($source)) {
            throw new RuntimeException('Unsafe WEB private runtime configuration.');
        }

        $values = @parse_ini_file($source, false, INI_SCANNER_RAW);
        if (!is_array($values)) {
            throw new RuntimeException('Invalid WEB private runtime configuration.');
        }
        $accepted = [];
        foreach ($values as $name => $value) {
            if (!is_string($name) || !is_string($value)
                || preg_match(
                    '/^(?:(?:WEB_|SIF_|REDSYS_|GROUPED_PAYMENT_)[A-Z0-9_]+'
                    . '|UC091_GROUP_QUOTE_HMAC_SECRET'
                    . '|UC107_CONFIRMATION_RECOVERY_(?:ENABLED|STAFF_ROLES)'
                    . '|UC107_RECOVERY_(?:PORTAL|SECRETARY)_HMAC_SECRET)$/D',
                    $name
                ) !== 1
                // The WEB process must not import private SIF database credentials.
                || preg_match('/^SIF_(?:DB_|LEGACY_DB_|LEGACY_INTRANET_DB_)/D', $name) === 1) {
                continue;
            }
            if (str_contains($value, "\0") || str_contains($value, "\n") || str_contains($value, "\r")) {
                throw new RuntimeException('Invalid WEB private runtime configuration.');
            }
            $accepted[$name] = $value;
        }

        $processEnv = getenv('SIF_ENV');
        $fileEnv = $accepted['SIF_ENV'] ?? null;
        if (is_string($fileEnv) && $processEnv !== false && trim($processEnv) !== ''
            && strtolower(trim($processEnv)) !== strtolower(trim($fileEnv))) {
            throw new RuntimeException('Conflicting WEB environment configuration.');
        }
        $environment = strtolower(trim((string) ($processEnv !== false && trim($processEnv) !== ''
            ? $processEnv : ($fileEnv ?? ''))));
        // Defend the three public WEB hosts against accidental cross-environment config.
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        $host = preg_replace('/:\d+$/D', '', $host);
        $hostEnvironments = [
            'web-dev.prisma.cat' => 'development',
            'web-pre.prisma.cat' => 'preproduction',
            'www.prisma.cat' => 'production',
            'prisma.cat' => 'production',
        ];
        if (isset($hostEnvironments[$host]) && $environment !== $hostEnvironments[$host]) {
            throw new RuntimeException('WEB host and environment mismatch.');
        }
        $processDatabase = getenv('WEB_DB_NAME');
        if (isset($accepted['WEB_DB_NAME']) && $processDatabase !== false
            && trim($processDatabase) !== '' && trim($processDatabase) !== trim($accepted['WEB_DB_NAME'])) {
            throw new RuntimeException('Conflicting WEB database configuration.');
        }

        // Process-level values win; the private INI fills missing values only.
        foreach ($accepted as $name => $value) {
            if (getenv($name) === false || ($name === 'SIF_ENV' && getenv($name) === '')) {
                putenv($name . '=' . $value);
            }
        }
        putenv('WEB_RUNTIME_SECRETS_LOADED=1');
        return true;
    }
}
