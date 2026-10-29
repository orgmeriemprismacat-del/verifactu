<?php
declare(strict_types=1);

/** UC106 Secretary channel: read-only local release preflight. No DB or session boot. */
final class Uc106SecretaryPreflight
{
    public const PUBLIC_FILES = [
        'enllac-pagament-curs.php', 'LegacyInvoiceReadContext.php',
        'LegacyInvoiceReadAuthorization.php', 'inc/comprovarSessio.php',
        'Intranet.php',
    ];
    public const PRIVATE_FILES = [
        'CourseCheckoutToken.php', 'inc/ExistingCoursePaymentAccess.php',
        'inc/PrismaPayUrls.php', 'inc/WebDatabaseConfig.php',
    ];

    /** Pure assessment: all inputs are booleans or paths already resolved by inspect(). */
    public static function assess(array $facts): array
    {
        $env = $facts['environment'] ?? null;
        $public = $facts['public_root'] ?? null;
        $private = $facts['private_root'] ?? null;
        $validRoots = is_string($public) && str_starts_with($public, '/')
            && is_string($private) && str_starts_with($private, '/');
        $checks = [
            'known_environment' => in_array($env,
                ['development', 'test', 'preproduction', 'production'], true),
            'public_root_resolved' => is_string($public) && str_starts_with($public, '/'),
            'private_root_resolved' => is_string($private) && str_starts_with($private, '/'),
            'private_outside_intranet_document_root' => $validRoots
                && $private !== $public && !str_starts_with($private, $public . '/'),
            'php_mysqli' => ($facts['extensions']['mysqli'] ?? false) === true,
            'php_ctype' => ($facts['extensions']['ctype'] ?? false) === true,
        ];
        foreach (self::PUBLIC_FILES as $file) {
            $checks['public_file:' . $file] = ($facts['public_files'][$file] ?? false) === true;
        }
        foreach (self::PRIVATE_FILES as $file) {
            // Each required file must resolve outside the public root, not only
            // its parent directory. A public-target symlink is a failure.
            $checks['private_file_outside_public:' . $file] =
                ($facts['private_files'][$file] ?? false) === true;
        }
        return [
            'ok' => !in_array(false, $checks, true),
            'scope' => 'READ_ONLY_LOCAL_CONFIGURATION_NO_HOST_ACCEPTANCE',
            'checks' => $checks,
            'not_verified' => [
                'secretary_real_session_and_page_permission',
                'web_database_and_verified_moodle_account_bindings',
                'payment_token_revocation_or_bank_settlement',
                'redsys_sif_aeat_http_smtp_e2e',
            ],
        ];
    }

    public static function inspect(): array
    {
        $public = realpath(dirname(__DIR__));
        $raw = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
        $private = is_string($raw) && str_starts_with($raw, '/') ? realpath($raw) : false;
        $publicFiles = [];
        foreach (self::PUBLIC_FILES as $file) {
            $path = $public === false ? false : realpath($public . '/' . $file);
            $publicFiles[$file] = $path !== false && is_file($path) && is_readable($path);
        }
        $privateFiles = [];
        foreach (self::PRIVATE_FILES as $file) {
            $path = $private === false ? false : realpath($private . '/' . $file);
            $privateFiles[$file] = $path !== false && is_file($path)
                && is_readable($path) && $public !== false
                && $path !== $public && !str_starts_with($path, $public . '/');
        }
        return self::assess([
            'environment' => getenv('SIF_ENV'),
            'public_root' => $public === false ? null : $public,
            'private_root' => $private === false ? null : $private,
            'public_files' => $publicFiles,
            'private_files' => $privateFiles,
            'extensions' => ['mysqli' => extension_loaded('mysqli'),
                'ctype' => extension_loaded('ctype')],
        ]);
    }
}

// Direct CLI use only. No include/bootstrap, credentials, SQL, or mutations.
if (isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
        exit;
    }
    $result = Uc106SecretaryPreflight::inspect();
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
}
