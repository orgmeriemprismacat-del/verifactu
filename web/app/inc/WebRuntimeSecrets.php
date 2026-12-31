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
    private static bool $loaded = false;
    private static ?array $databaseBundle = null;
    private const DB_KEYS = ['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT'];

    public static function load(string $webRoot): bool
    {
        // The flat PAY release has its own runtime; do not read a WEB INI there.
        if (basename(dirname(__DIR__)) !== 'app') return false;
        if (self::$attempted) {
            return self::$loaded;
        }
        self::$attempted = true;
        self::$loaded = false;
        self::$databaseBundle = null;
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

        // WEB DEV uses one complete private database bundle if the PHP/FastCGI
        // environment is incomplete. Keep it in request-local memory: an SAPI
        // may shadow putenv(), so raw getenv() is not the canonical connection.
        $dev = $environment === 'development' && self::isWebDev();
        $prod = $environment === 'production';
        $raw = $local = [];
        if ($dev || $prod) {
            foreach (self::DB_KEYS as $key) {
                $raw[$key] = getenv($key);
                $local[$key] = getenv($key, true);
            }
            self::$databaseBundle = $prod
                ? self::selectProductionDatabaseBundle($accepted, $raw, $local)
                : self::selectDevDatabaseBundle($accepted, $raw, $local);
        }

        // All other settings (in particular flags) retain old precedence.
        // On DEV do not combine an incomplete private DB bundle with a partial
        // process account. The selected complete bundle owns all DB fields.
        foreach ($accepted as $name => $value) {
            if (($dev || $prod) && in_array($name, self::DB_KEYS, true)) continue;
            if (getenv($name) === false || ($name === 'SIF_ENV' && getenv($name) === '')) {
                if (!putenv($name . '=' . $value)) {
                    throw new RuntimeException('WEB private runtime configuration import failed.');
                }
            }
        }
        if (self::$databaseBundle !== null) {
            // Compatibility for code outside the reviewed WEB consumers. If
            // SAPI masks these variables the validated accessor still works.
            foreach (self::$databaseBundle as $key => $value) {
                if ($raw[$key] === false || self::blankDb($key, $raw[$key])) {
                    // The bundle is already validated. Failure to publish a
                    // compatibility environment value does not discard it.
                    if (function_exists('putenv')) putenv($key . '=' . $value);
                }
            }
            $shadowed = [];
            foreach (self::$databaseBundle as $key => $value) {
                if (getenv($key) !== $value) $shadowed[] = $key;
            }
            error_log('WEB_RUNTIME_DB_CONFIG result=PRIVATE_BUNDLE_SELECTED'
                .' env_shadowed='.($shadowed === [] ? '0' : '1')
                .' fields='.($shadowed === [] ? 'NONE' : implode(',', $shadowed))
                .' build=WEB-DB-CONFIG-20261230-02');
        }
        self::$loaded = true;
        putenv('WEB_RUNTIME_SECRETS_LOADED=1');
        return true;
    }

    /** True only when this request actually parsed the private WEB INI. */
    public static function loaded(): bool
    {
        return self::$loaded;
    }

    /** One source for the five WEB DB keys, not a general secret/flag loader. */
    public static function databaseValue(string $name): string|false
    {
        if (!in_array($name, self::DB_KEYS, true)) {
            throw new InvalidArgumentException('Unknown WEB database configuration key.');
        }
        if (self::$databaseBundle === null) return getenv($name);
        $environment = getenv('SIF_ENV');
        $valid = self::$databaseBundle['WEB_DB_NAME'] === 'web_dev'
            ? self::isWebDev() && $environment === 'development'
            : basename(dirname(__DIR__)) === 'app' && $environment === 'production'
                && in_array(self::$databaseBundle['WEB_DB_NAME'], ['gestio','web'], true);
        if (!$valid) {
            throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID', 503);
        }
        // Preserve the writer's revalidation: a request cannot switch to a
        // different host, account or schema after choosing its private bundle.
        foreach (self::$databaseBundle as $key => $configured) {
            foreach ([getenv($key), getenv($key, true)] as $present) {
                if ($present === false || self::blankDb($key, $present)) continue;
                if (!self::sameDb($key, $configured, $present)) {
                    error_log('WEB_RUNTIME_DB_CONFIG result=PRIVATE_BUNDLE_CHANGED field='.$key
                        .' build=WEB-DB-CONFIG-20261230-02');
                    throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID', 503);
                }
            }
        }
        return self::$databaseBundle[$name];
    }

    private static function isWebDev(): bool
    {
        return basename(dirname(__DIR__)) === 'app'
            && in_array(strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? ''))),
                ['web-dev.prisma.cat', 'web-dev.prisma.cat:443'], true);
    }

    private static function blankDb(string $name, string $value): bool
    {
        return $name === 'WEB_DB_PASSWORD' ? $value === '' : trim($value) === '';
    }

    private static function sameDb(string $name, string $expected, string $actual): bool
    {
        return $name === 'WEB_DB_PASSWORD' ? hash_equals($expected, $actual) : trim($expected) === trim($actual);
    }

    /**
     * PROD selects one complete source (private INI, SAPI or process-local).
     * A partial competing source may only corroborate it; never assemble two
     * accounts field by field. This also handles empty FastCGI masks safely.
     */
    private static function selectProductionDatabaseBundle(array $accepted, array $raw, array $local): ?array
    {
        $required = ['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD'];
        $complete = static function (array $source) use ($required): bool {
            foreach ($required as $key) {
                if (!is_string($source[$key] ?? null) || self::blankDb($key,$source[$key])) return false;
            }
            return true;
        };
        $source = null;
        foreach ([$accepted,$raw,$local] as $candidate) {
            if ($complete($candidate)) { $source = $candidate; break; }
        }
        if ($source === null) {
            // No account at all is safe to leave unloaded; a DB consumer
            // will deny it. Never import a partial account.
            foreach ([$accepted,$raw,$local] as $candidate) {
                foreach (self::DB_KEYS as $key) {
                    if (is_string($candidate[$key] ?? null) && !self::blankDb($key,$candidate[$key])) {
                        throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID',503);
                    }
                }
            }
            return null;
        }
        $bundle = [];
        foreach ($required as $key) $bundle[$key] = $source[$key];
        $bundle['WEB_DB_NAME'] = trim($bundle['WEB_DB_NAME']);
        $port = $source['WEB_DB_PORT'] ?? false;
        $bundle['WEB_DB_PORT'] = is_string($port) && trim($port) !== '' ? trim($port) : '3306';
        if (!in_array($bundle['WEB_DB_NAME'],['gestio','web'],true)
            || str_starts_with(strtolower(trim($bundle['WEB_DB_HOST'])),'p:')
            || preg_match('/[\x00-\x1F\x7F]/',implode('', $bundle)) !== 0
            || !ctype_digit($bundle['WEB_DB_PORT'])
            || (int)$bundle['WEB_DB_PORT'] < 1 || (int)$bundle['WEB_DB_PORT'] > 65535) {
            throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID',503);
        }
        foreach ([$accepted,$raw,$local] as $sourceIndex=>$candidate) {
            // An explicitly empty private/process-local password in a configured account is not
            // permission to replace it with a different source's password.
            $hasIdentity = false;
            foreach (['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER'] as $key) {
                if (is_string($candidate[$key] ?? null) && !self::blankDb($key,$candidate[$key])) $hasIdentity = true;
            }
            // A blank raw SAPI value can mask a valid complete bundle, as
            // on DEV; never treat it as a different account by itself.
            if ($sourceIndex!==1 && $hasIdentity && ($candidate['WEB_DB_PASSWORD'] ?? null) === '') {
                throw new RuntimeException('Conflicting WEB private database configuration.',503);
            }
            foreach ($bundle as $key => $value) {
                $present = $candidate[$key] ?? false;
                if ($present === false || self::blankDb($key,$present)) continue;
                if (!self::sameDb($key,$value,$present)) {
                    throw new RuntimeException('Conflicting WEB private database configuration.',503);
                }
            }
        }
        return $bundle;
    }

    /**
     * Resolve an entire bundle, never a mixture of two accounts. Fixed field
     * names only in diagnostics. Separate SAPI and local process views allow
     * tests to exercise FastCGI masking without a MySQL server.
     * @param array<string,string> $accepted
     * @param array<string,string|false> $raw
     * @param array<string,string|false> $local
     * @return array<string,string>|null
     */
    private static function selectDevDatabaseBundle(array $accepted, array $raw, array $local): ?array
    {
        $required = ['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER','WEB_DB_PASSWORD'];
        $missing = [];
        foreach ($required as $key) {
            if ($raw[$key] === false || self::blankDb($key, $raw[$key])) $missing[] = $key;
        }
        $portNeeded = ($raw['WEB_DB_PORT'] === false || self::blankDb('WEB_DB_PORT', $raw['WEB_DB_PORT']))
            && isset($accepted['WEB_DB_PORT']) && trim($accepted['WEB_DB_PORT']) !== '';
        if ($missing === [] && !$portNeeded) return null;

        $privateMissing = [];
        foreach ($required as $key) {
            if (!isset($accepted[$key]) || self::blankDb($key, $accepted[$key])) $privateMissing[] = $key;
        }
        $port = $accepted['WEB_DB_PORT'] ?? '';
        if ($port === '') $port = '3306';
        if ($privateMissing !== [] || trim($accepted['WEB_DB_NAME'] ?? '') !== 'web_dev'
            || str_starts_with(strtolower(trim($accepted['WEB_DB_HOST'] ?? '')), 'p:')
            || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            error_log('WEB_RUNTIME_DB_CONFIG result=PRIVATE_BUNDLE_INCOMPLETE'
                .' fields='.($privateMissing === [] ? 'INVALID_SCOPE_OR_PORT' : implode(',', $privateMissing))
                .' build=WEB-DB-CONFIG-20261230-02');
            return null;
        }
        $bundle = [];
        foreach ($required as $key) $bundle[$key] = $accepted[$key];
        $bundle['WEB_DB_PORT'] = $port;

        // A completely missing runtime identity (the reported DEV incident)
        // is not a competing account. Keep rejecting a deliberately empty
        // local password on a partially configured process account.
        $identityMissing = count(array_intersect(['WEB_DB_NAME','WEB_DB_HOST','WEB_DB_USER'], $missing)) === 3;
        if (!$identityMissing && $local['WEB_DB_PASSWORD'] === '') {
            error_log('WEB_RUNTIME_DB_CONFIG result=PRIVATE_BUNDLE_CONFLICT field=WEB_DB_PASSWORD'
                .' build=WEB-DB-CONFIG-20261230-02');
            throw new RuntimeException('Conflicting WEB private database configuration.', 503);
        }
        foreach ($bundle as $key => $configured) {
            foreach ([$raw[$key], $local[$key]] as $present) {
                if ($present === false || self::blankDb($key, $present)) continue;
                if (!self::sameDb($key, $configured, $present)) {
                    error_log('WEB_RUNTIME_DB_CONFIG result=PRIVATE_BUNDLE_CONFLICT field='.$key
                        .' build=WEB-DB-CONFIG-20261230-02');
                    throw new RuntimeException('Conflicting WEB private database configuration.', 503);
                }
            }
        }
        return $bundle;
    }
}
