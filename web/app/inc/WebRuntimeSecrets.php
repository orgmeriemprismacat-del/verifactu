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
    /** Only values verified against a complete, same-environment private bundle. */
    private static array $verifiedDevBlankValues = [];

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
                    '/^(?:(?:WEB_|SIF_|REDSYS_|GROUPED_PAYMENT_|PRISMA_CAMPUS_)[A-Z0-9_]+'
                    . '|UC[0-9]{3}[A-Z]?_[A-Z0-9_]+)$/D',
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

        // DEV hosting may expose empty FPM placeholders. A blank is not a
        // credential. Repair only from the same complete private WEB bundle
        // and never replace a non-empty password or import PAY/SIF.
        $fill = [];
        if ($environment === 'development' && in_array(strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? ''))),
            ['web-dev.prisma.cat', 'web-dev.prisma.cat:443'], true)) {
            $fill = self::devDatabaseBlankFill($accepted);
        }

        // All other process-level values retain their original precedence.
        foreach ($accepted as $name => $value) {
            if (getenv($name) === false || ($name === 'SIF_ENV' && getenv($name) === '')
                || isset($fill[$name])) {
                if (!putenv($name . '=' . $value)) {
                    throw new RuntimeException('WEB private runtime configuration import failed.');
                }
            }
        }
        // FPM can shadow putenv with an empty SAPI variable. Keep only the
        // validated blanks, and require the process-local value to match at read time.
        foreach ($fill as $name => $_) self::$verifiedDevBlankValues[$name] = $accepted[$name];
        putenv('WEB_RUNTIME_SECRETS_LOADED=1');
        if ($fill !== []) {
            // Some SAPIs can shadow putenv(); never claim the fill worked if
            // the effective runtime value is still different.
            $effective = true;
            foreach ($fill as $name => $_) {
                if (self::databaseValue($name) !== $accepted[$name]) $effective = false;
            }
            error_log('WEB_RUNTIME_DB_CONFIG result='.($effective ? 'PRIVATE_BLANKS_FILLED' : 'PRIVATE_FILL_NOT_EFFECTIVE')
                .' fields='.implode(',', array_keys($fill)).' build=WEB-DB-CONFIG-20261230-02');
        }
        return true;
    }

    /** Read an effective DEV DB setting even if an empty FPM variable shadows putenv. */
    public static function databaseValue(string $name): string|false
    {
        $value = getenv($name);
        if (!isset(self::$verifiedDevBlankValues[$name])
            || getenv('SIF_ENV') !== 'development'
            || !in_array(strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? ''))),
                ['web-dev.prisma.cat', 'web-dev.prisma.cat:443'], true)) return $value;
        $blank = $value === false || ($name === 'WEB_DB_PASSWORD' ? $value === '' : trim($value) === '');
        $local = getenv($name, true);
        // Do not repair a subsequent nonblank override, a changed local value,
        // or an absent/unvalidated secret. Password bytes are never trimmed.
        if ($blank && is_string($local) && hash_equals(self::$verifiedDevBlankValues[$name], $local)) return $local;
        return $value;
    }

    /** @param array<string,string> $accepted @return array<string,true> */
    private static function devDatabaseBlankFill(array $accepted): array
    {
        $required = ['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD'];
        $keys = [...$required, 'WEB_DB_PORT'];
        $fillable = $keys;
        $blank = static function (string $name, string $value): bool {
            return $name === 'WEB_DB_PASSWORD' ? $value === '' : trim($value) === '';
        };
        $empty = [];
        foreach ($fillable as $name) {
            $current = getenv($name);
            if ($current !== false && $blank($name, $current)
                && ($name !== 'WEB_DB_PORT' || isset($accepted[$name]) && !$blank($name, $accepted[$name]))) {
                $empty[$name] = true;
            }
        }
        if ($empty === []) return [];

        $complete = true;
        foreach ($required as $name) {
            if (!isset($accepted[$name]) || $blank($name, $accepted[$name])) $complete = false;
        }
        $filePort = $accepted['WEB_DB_PORT'] ?? '';
        if (!$complete || trim($accepted['WEB_DB_NAME'] ?? '') !== 'web_dev'
            || str_starts_with(strtolower(trim($accepted['WEB_DB_HOST'] ?? '')), 'p:')
            || ($filePort !== '' && (!ctype_digit($filePort) || (int)$filePort < 1 || (int)$filePort > 65535))) {
            error_log('WEB_RUNTIME_DB_CONFIG result=PRIVATE_BUNDLE_INCOMPLETE fields='.implode(',', array_keys($empty))
                .' build=WEB-DB-CONFIG-20261230-02');
            return [];
        }

        // Refuse rather than combine an alternate process host/account with
        // private values. Passwords are compared byte-for-byte, never logged.
        foreach ($keys as $name) {
            $configured = $accepted[$name] ?? ($name === 'WEB_DB_PORT' ? '3306' : null);
            if ($name === 'WEB_DB_PORT' && $configured === '') $configured = '3306';
            // Check both SAPI and local process layers; an empty placeholder
            // is not a usable credential, but any nonblank mismatch is a conflict.
            foreach ([getenv($name), getenv($name, true)] as $current) {
                if ($current === false || $blank($name, $current)) continue;
                $same = is_string($configured) && ($name === 'WEB_DB_PASSWORD'
                    ? hash_equals($configured, $current)
                    : trim($configured) === trim($current));
                if (!$same) {
                    error_log('WEB_RUNTIME_DB_CONFIG result=PRIVATE_BUNDLE_CONFLICT field='.$name
                        .' build=WEB-DB-CONFIG-20261230-02');
                    throw new RuntimeException('Conflicting WEB private database configuration.');
                }
            }
        }
        return $empty;
    }
}
