<?php
declare(strict_types=1);

/**
 * UC-106 read-only campus configuration preflight.
 * No database or network connections, no Moodle bootstrap, no secret output.
 * CLI only. Passing this preflight NEVER authorizes DDL, bindings, flags or deployment.
 */
final class Uc106RuntimePreflight
{
    private const PORTAL_FILES = [
        'meus-cursos.php',
        'pagaments-cursos.php',
        'inc/CampusPaymentSession.php',
        'inc/Uc106StudentShellAuth.php',
        'ajax/cursos/contextPagament.php',
        'ajax/cursos/obtenirUrlPagament.php',
        'js/course-payment.js',
        'css/variables.css',
        'css/general.css',
        'css/forms.css',
        'css/table.css',
        'css/table-responsive.css',
        'css/alerts.css',
        'css/modals.css',
        'css/meus-cursos.css',
        'img/sidebar.jpg',
    ];
    // The canonical 'meus-cursos.php' still includes this legacy auth gate.
    // Its absence must never be reported as a ready campus entrypoint.
    private const LEGACY_SHELL_FILES = ['inc/comprovarSessio.php'];
    private const LEGACY_PRODUCTION_JS = ['js/general.js', 'js/meus-cursos.js'];
    private const PRIVATE_FILES = [
        'CourseCheckoutToken.php',
        'inc/ExistingCoursePaymentAccess.php',
        'inc/PrismaPayUrls.php',
        'inc/WebDatabaseConfig.php',
        'inc/Uc106VerifiedCampusAccess.php',
    ];
    private const UC107_PORTAL_FILES = [
        'ajax/cursos/obtenirUrlConfirmacio.php',
        'js/course-confirmation.js',
    ];
    private const UC107_PRIVATE_FILES = [
        'inc/Uc107RecoveryPrivateClient.php',
        'inc/Uc107RecoverySignedProtocol.php',
    ];

    /**
     * Pure policy evaluator for fixture testing. $paths and $extensions hold
     * booleans, never file contents, credentials or student information.
     * @param array<string,string> $env
     * @param array<string,bool> $paths
     * @param array<string,bool> $extensions
     * @return array{uc:string,scope:string,ok:bool,checks:array<string,bool>,not_verified:list<string>}
     */
    public static function assess(array $env, array $paths, array $extensions): array
    {
        $get = static fn (string $key): string => $env[$key] ?? '';
        $environment = $get('SIF_ENV');
        $allowed = in_array($environment, ['development','test','preproduction','production'], true);
        $origin = $get('PRISMA_CAMPUS_EXPECTED_ORIGIN');
        $parts = $origin === '' ? false : parse_url($origin);
        $originValid = is_array($parts) && ($parts['scheme'] ?? '') === 'https'
            && is_string($parts['host'] ?? null) && $parts['host'] !== ''
            && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['port']) && !isset($parts['path'])
            && !isset($parts['query']) && !isset($parts['fragment'])
            && $origin === 'https://' . $parts['host']
            && preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])$/D', $parts['host']) === 1
            && str_contains($parts['host'], '..') === false;
        $productionCampus = $origin === 'https://campus.prisma.cat';
        $originEnvironmentValid = $originValid && ($environment === 'production'
            ? $productionCampus : (!$productionCampus && $allowed));

        $name = trim($get('WEB_DB_NAME'));
        $expected = [
            'development' => ['web_dev'],
            'preproduction' => ['web_pre'],
            'production' => ['gestio','web'],
        ];
        $webNameOk = isset($expected[$environment])
            && in_array($name, $expected[$environment], true);
        if ($environment === 'test') {
            $webNameOk = preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $name) === 1
                && in_array(trim($get('WEB_DB_HOST')), ['localhost','127.0.0.1','::1'], true);
        }
        $port = $get('WEB_DB_PORT');
        $dbPortOk = $port === '' || (preg_match('/^[0-9]+$/D', $port) === 1
            && (int)$port > 0 && (int)$port <= 65535);
        $secret = $get('UC014_COURSE_CHECKOUT_HMAC_SECRET');
        $recoveryOn = $get('UC107_CONFIRMATION_RECOVERY_ENABLED') === '1';
        $recoveryFlagValid = in_array($get('UC107_CONFIRMATION_RECOVERY_ENABLED'), ['', '0', '1'], true);
        $portalSecret = $get('UC107_RECOVERY_PORTAL_HMAC_SECRET');
        $secretarySecret = $get('UC107_RECOVERY_SECRETARY_HMAC_SECRET');
        $masterSecret = $get('UC107_CONFIRMATION_RECOVERY_MASTER_KEY');

        $checks = [
            'known_environment' => $allowed,
            'campus_https_origin' => $originValid,
            'campus_environment_isolation' => $originEnvironmentValid,
            'campus_config_readable' => $paths['campus_config'] ?? false,
            'campus_config_outside_portal' => $paths['config_outside_portal'] ?? false,
            'private_code_root_readable' => $paths['private_root'] ?? false,
            'private_root_outside_portal_root' => $paths['private_outside_portal'] ?? false,
            'web_db_environment' => $webNameOk,
            'web_db_connection_fields' => trim($get('WEB_DB_HOST')) !== ''
                && trim($get('WEB_DB_USER')) !== ''
                && trim($get('WEB_DB_PASSWORD')) !== '' && $dbPortOk,
            'course_hmac_present' => strlen($secret) >= 32 && trim($secret) !== '',
            'php_mysqli' => $extensions['mysqli'] ?? false,
            'php_ctype' => $extensions['ctype'] ?? false,
            'uc107_flag_recognized' => $recoveryFlagValid,
        ];
        foreach (self::PORTAL_FILES as $path) {
            $checks['portal_file:' . $path] = $paths['portal:' . $path] ?? false;
        }
        // Only production executes the serialized legacy Moodle shell.
        // DEV/PRE/TEST use Uc106StudentShellAuth and a live Moodle principal.
        if ($environment === 'production') {
            $checks['legacy_shell_bootstrap_readable'] = $paths['legacy_bootstrap'] ?? false;
            $checks['legacy_shell_matches_session_config'] = $paths['legacy_config_consistent'] ?? false;
            foreach (self::LEGACY_SHELL_FILES as $path) {
                $checks['legacy_shell_file:' . $path] = $paths['portal:' . $path] ?? false;
            }
        }
        // Only the real production campus can execute the inherited JS
        // with hard-coded campus.prisma.cat AJAX paths.
        if ($environment === 'production') {
            foreach (self::LEGACY_PRODUCTION_JS as $path) {
                $checks['production_legacy_js:' . $path] = $paths['portal:' . $path] ?? false;
            }
        }
        foreach (self::PRIVATE_FILES as $path) {
            $checks['private_file:' . $path] = $paths['private:' . $path] ?? false;
        }
        if ($recoveryOn) {
            $checks['uc107_web_environment_supported'] = $environment !== 'test' && $allowed;
            $checks['uc107_scoped_secret'] = strlen($portalSecret) >= 32
                && strlen($portalSecret) <= 4096 && trim($portalSecret) !== ''
                && !hash_equals($portalSecret, $secret);
            $checks['uc107_no_other_channel_secret'] = $secretarySecret === '';
            $checks['uc107_no_web_master_secret'] = $masterSecret === '';
            $checks['uc107_php_curl'] = $extensions['curl'] ?? false;
            foreach (self::UC107_PORTAL_FILES as $path) {
                $checks['uc107_portal_file:' . $path] = $paths['portal:' . $path] ?? false;
            }
            foreach (self::UC107_PRIVATE_FILES as $path) {
                $checks['uc107_private_file:' . $path] = $paths['private:' . $path] ?? false;
            }
        }
        return [
            'uc' => 'UC-106',
            'scope' => 'OFFLINE_CONFIG_ONLY',
            'ok' => !in_array(false, $checks, true),
            'checks' => $checks,
            'not_verified' => [
                'moodle_live_session', 'web_mysql_schema_and_grants',
                'uc106_real_username_web_owner_correspondence_and_collisions',
                'web_pay_sif_http_and_redsys', 'production_activation',
            ],
        ];
    }

    /** Values used for assessment are held only in memory and never emitted. */
    public static function inspectHost(): array
    {
        $vars = [
            'SIF_ENV', 'PRISMA_CAMPUS_EXPECTED_ORIGIN',
            'WEB_DB_HOST','WEB_DB_NAME','WEB_DB_USER','WEB_DB_PASSWORD','WEB_DB_PORT',
            'UC014_COURSE_CHECKOUT_HMAC_SECRET',
            'UC107_CONFIRMATION_RECOVERY_ENABLED',
            'UC107_RECOVERY_PORTAL_HMAC_SECRET',
            'UC107_RECOVERY_SECRETARY_HMAC_SECRET',
            'UC107_CONFIRMATION_RECOVERY_MASTER_KEY',
        ];
        $env = [];
        foreach ($vars as $var) {
            $value = getenv($var);
            $env[$var] = is_string($value) ? $value : '';
        }
        $portalRoot = realpath(dirname(__DIR__));
        $privateConfigured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
        $privateRoot = is_string($privateConfigured) && str_starts_with($privateConfigured, '/')
            ? realpath($privateConfigured) : false;
        $configPath = getenv('PRISMA_CAMPUS_CONFIG_FILE');
        $config = is_string($configPath) && str_starts_with($configPath, '/')
            ? realpath($configPath) : false;
        // The shell uses require('../config.php') but the modern API
        // boots PRISMA_CAMPUS_CONFIG_FILE. Divergent bootstraps risk pointing
        // the two entrypoints at different Moodle sessions/instances.
        $legacyBootstrap = $portalRoot !== false
            ? realpath(dirname($portalRoot) . '/config.php') : false;
        $paths = [
            'legacy_bootstrap' => $legacyBootstrap !== false
                && is_file($legacyBootstrap) && is_readable($legacyBootstrap),
            'legacy_config_consistent' => $legacyBootstrap !== false
                && $config !== false && $legacyBootstrap === $config,
            'campus_config' => $config !== false && is_file($config) && is_readable($config),
            'config_outside_portal' => $portalRoot !== false && $config !== false
                && $config !== $portalRoot
                && !str_starts_with($config, $portalRoot . '/'),
            'private_root' => $privateRoot !== false && is_dir($privateRoot) && is_readable($privateRoot),
            'private_outside_portal' => $portalRoot !== false && $privateRoot !== false
                && $privateRoot !== $portalRoot
                && !str_starts_with($privateRoot, $portalRoot . '/'),
        ];
        $legacyFiles = $env['SIF_ENV'] === 'production'
            ? array_merge(self::LEGACY_SHELL_FILES, self::LEGACY_PRODUCTION_JS)
            : [];
        foreach (array_merge(self::PORTAL_FILES, $legacyFiles,
            $env['UC107_CONFIRMATION_RECOVERY_ENABLED'] === '1' ? self::UC107_PORTAL_FILES : []) as $file) {
            $p = $portalRoot !== false ? $portalRoot . '/' . $file : false;
            $paths['portal:' . $file] = $p !== false && is_file($p) && is_readable($p);
        }
        foreach (array_merge(self::PRIVATE_FILES,
            $env['UC107_CONFIRMATION_RECOVERY_ENABLED'] === '1' ? self::UC107_PRIVATE_FILES : []) as $file) {
            $p = $privateRoot !== false ? $privateRoot . '/' . $file : false;
            $paths['private:' . $file] = $p !== false && is_file($p) && is_readable($p);
        }
        return self::assess($env, $paths, [
            'mysqli' => extension_loaded('mysqli'),
            'ctype' => extension_loaded('ctype'),
            'curl' => extension_loaded('curl'),
        ]);
    }
}

if (isset($_SERVER['SCRIPT_FILENAME'])
    && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
        exit(1);
    }
    try {
        $result = Uc106RuntimePreflight::inspectHost();
        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
        exit($result['ok'] ? 0 : 2);
    } catch (Throwable $failure) {
        // Do not disclose paths, credentials, student data or exception details.
        fwrite(STDERR, "UC106 preflight unavailable\n");
        exit(2);
    }
}
