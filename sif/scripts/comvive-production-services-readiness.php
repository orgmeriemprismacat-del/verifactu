<?php
declare(strict_types=1);

/**
 * Private PAY PROD cron, no arguments. No writes except aggregate JSON report.
 * Bank: verified TLS handshake only, no HTTP/bank parameters. Callback: GET
 * only, expected 405/Allow POST. SMTP: connect/EHLO/STARTTLS/QUIT only, never
 * AUTH, MAIL FROM, RCPT TO or DATA. No claims, flags, invoice or PDF creation.
 */
// Some Comvive scheduler commands use CGI PHP without an HTTP request.
if (PHP_SAPI !== 'cli' && (isset($_SERVER['REQUEST_METHOD']) || isset($_SERVER['REMOTE_ADDR'])
    || isset($_SERVER['SERVER_PROTOCOL']) || !in_array(PHP_SAPI, ['cgi', 'cgi-fcgi'], true))) {
    http_response_code(404);
    exit(2);
}

final class ProductionServicesReadiness
{
    private const NAME = 'production-services-readiness-last.json';
    private const SCOPE = 'PAY_PROD_SERVICES_READINESS_V5';
    private const CALLBACK = 'https://pay.prisma.cat/api/redsys/callback.php';

    /** Never echo arbitrary environment content or a runtime filesystem path. */
    private static function environmentLabel(mixed $value): string
    {
        if ($value === false || $value === null || $value === '') return 'UNSET';
        if (!is_string($value)) return 'UNRECOGNIZED';
        if (in_array($value, ['production','preproduction','development','test','local'], true)) return $value;
        return strtolower(trim($value)) === 'production' ? 'NON_CANONICAL_PRODUCTION' : 'UNRECOGNIZED';
    }

    /** Inspect the same selection as config/load-runtime-secrets.php BEFORE
     * it runs. No change to source precedence, no fallback across environments,
     * no returned path, raw INI value or credential. */
    public static function bootstrapEvidence(string $root): array
    {
        $explicit = getenv('SIF_RUNTIME_SECRETS_FILE');
        $application = $root . '/private/config/runtime-secrets.ini';
        $parent = dirname($root) . '/private/config/runtime-secrets.ini';
        // Code hashes, never a hash of the INI or secrets. Useful even if
        // the cron refuses the environment before opening any connection.
        $codeHashes = [];
        foreach (['config/sif.php', 'config/load-runtime-secrets.php', 'src/autoload.php',
            'config/SifDatabaseCredentialBoundary.php', 'src/Service/FiscalRuntimeFlags.php'] as $name) {
            $code = $root . '/' . $name;
            $codeHashes[$name] = is_file($code) && is_readable($code) ? hash_file('sha256', $code) : null;
        }
        $out = [
            'php_sapi' => PHP_SAPI,
            'php_version' => PHP_VERSION,
            'process_environment_before' => self::environmentLabel(getenv('SIF_ENV')),
            'ini_source' => 'NONE',
            'bootstrap_code_sha256' => $codeHashes,
            'diagnostic_code_sha256' => hash_file('sha256', __FILE__),
            'default_application_ini_present' => is_file($application),
            'default_parent_ini_present' => is_file($parent),
            'ini_state' => 'NOT_FOUND',
            'ini_parse_error_line' => null,
            'ini_environment' => 'UNSET',
        ];
        $file = null;
        if (is_string($explicit) && trim($explicit) !== '') {
            $out['ini_source'] = 'EXPLICIT';
            $file = trim($explicit);
        } elseif ($out['default_application_ini_present'] && $out['default_parent_ini_present']) {
            $out['ini_source'] = 'AMBIGUOUS_DEFAULT';
            $out['ini_state'] = 'AMBIGUOUS';
            return $out;
        } elseif ($out['default_application_ini_present']) {
            $out['ini_source'] = 'APPLICATION_DEFAULT';
            $file = $application;
        } elseif ($out['default_parent_ini_present']) {
            $out['ini_source'] = 'PARENT_DEFAULT';
            $file = $parent;
        }
        if ($file === null || !is_file($file)) return $out;
        if (!is_readable($file)) { $out['ini_state'] = 'UNREADABLE'; return $out; }
        // PHP may include private values or the absolute path in its parser
        // warning. Capture only the numeric line suffix; never emit the warning.
        $line = null;
        set_error_handler(static function (int $severity, string $message) use (&$line): bool {
            if ($severity === E_WARNING && preg_match('/\bon line ([1-9][0-9]*)\s*$/D', $message, $match) === 1) {
                $number = filter_var($match[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($number !== false) $line = $number;
            }
            return true;
        }, E_WARNING);
        try {
            $values = parse_ini_file($file, false, INI_SCANNER_RAW);
            if (!is_array($values)) {
                $out['ini_state'] = 'INVALID_INI';
                $out['ini_parse_error_line'] = $line;
                return $out;
            }
            $out['ini_state'] = 'READABLE_INI';
            $out['ini_environment'] = self::environmentLabel($values['SIF_ENV'] ?? null);
        } catch (Throwable $ignored) {
            $out['ini_state'] = 'INVALID_INI';
            $out['ini_parse_error_line'] = $line;
        } finally {
            restore_error_handler();
        }
        return $out;
    }

    /** Used by normal and failed bootstrap; only allowlisted labels. */
    private static function reportBase(array $evidence, ?array $config = null): array
    {
        return [
            'scope' => self::SCOPE, 'timestamp_utc' => gmdate('c'),
            'ok' => false, 'production_authorized' => false, 'environment_verified' => false,
            'stage' => 'ENVIRONMENT',
            'environment' => $evidence + [
                'process_environment_after' => self::environmentLabel(getenv('SIF_ENV')),
                'config_environment' => self::environmentLabel($config['env'] ?? null),
                'runtime_loader_initialized' => defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED'),
                'runtime_loader_marker_set' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
            ],
            'source_sha256' => [], 'release' => [], 'redsys' => [], 'smtp' => [], 'pdf' => [],
            'limits' => ['NO_PAYMENT', 'NO_SMTP_AUTH_OR_MESSAGE', 'NO_PDF_GENERATION',
                'NO_FISCAL_OR_COMMERCIAL_WRITE', 'NO_FLAG_CHANGE', 'NO_CUTOVER_AUTHORIZATION'],
        ];
    }

    /** Report only fixed codes from known guards; never a general exception message. */
    private static function bootstrapReason(?Throwable $error): string
    {
        if ($error === null) return 'BOOTSTRAP_NOT_READY';
        $message = $error->getMessage();
        $known = [
            'SIF_DB_ENVIRONMENT_UNKNOWN', 'SIF_DB_ROLE_UNKNOWN', 'SIF_TEST_DATABASE_TARGET_NOT_ISOLATED',
            'SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES', 'SIF_DB_USER_REUSED_ACROSS_DATABASES',
        ];
        foreach (['DB', 'LEGACY_DB', 'LEGACY_INTRANET_DB'] as $role) {
            foreach (['SIF_DB_WRONG_ENVIRONMENT_', 'SIF_DB_CREDENTIAL_CONFIGURATION_INVALID_',
                'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_'] as $prefix) $known[] = $prefix . $role;
        }
        if (in_array($message, $known, true)) return $message;
        return match ($message) {
            'Invalid fiscal runtime flag: SIF_AEAT_ENABLED' => 'INVALID_SIF_AEAT_ENABLED',
            'Invalid fiscal runtime flag: SIF_FISCAL_QR_ENABLED' => 'INVALID_SIF_FISCAL_QR_ENABLED',
            'Private fiscal runtime configuration was not initialized.' => 'FISCAL_RUNTIME_NOT_INITIALIZED',
            'Invalid AEAT queue retry setting.' => 'INVALID_AEAT_RETRY_SETTING',
            'Invalid AEAT queue retry backoff configuration.' => 'INVALID_AEAT_RETRY_BACKOFF',
            'Private runtime secrets file contains invalid value.' => 'RUNTIME_INI_INVALID_VALUE',
            'Runtime PHP too old' => 'PHP_VERSION_UNSUPPORTED',
            default => 'BOOTSTRAP_NOT_READY',
        };
    }

    /** Independently report the named invalid settings without exposing values.
     * This mirrors only the numeric/boolean syntax, not any authorization. */
    private static function invalidScalarSettings(): array
    {
        $invalid = [];
        foreach (['SIF_AEAT_ENABLED', 'SIF_FISCAL_QR_ENABLED'] as $name) {
            if (!in_array(getenv($name), [false, '0', '1'], true)) $invalid[] = $name;
        }
        $numbers = [];
        foreach (['SIF_AEAT_MAX_ATTEMPTS' => 3, 'SIF_AEAT_BASE_RETRY_SECONDS' => 60,
            'SIF_AEAT_MAX_RETRY_SECONDS' => 3600] as $name => $default) {
            $raw = getenv($name);
            if ($raw === false) { $numbers[$name] = $default; continue; }
            $digits = ltrim($raw, '0');
            $limit = (string) PHP_INT_MAX;
            if ($raw === '' || !ctype_digit($raw) || $digits === '' || strlen($digits) > strlen($limit)
                || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
                $invalid[] = $name;
                continue;
            }
            $numbers[$name] = (int) $digits;
        }
        if (isset($numbers['SIF_AEAT_BASE_RETRY_SECONDS'], $numbers['SIF_AEAT_MAX_RETRY_SECONDS'])
            && $numbers['SIF_AEAT_BASE_RETRY_SECONDS'] > $numbers['SIF_AEAT_MAX_RETRY_SECONDS']) {
            $invalid[] = 'SIF_AEAT_RETRY_BACKOFF_ORDER';
        }
        return $invalid;
    }

    public static function bootstrapFailure(array $evidence, ?Throwable $error = null,
        string $step = 'BOOTSTRAP', ?array $config = null, ?string $root = null): array
    {
        $report = self::reportBase($evidence, $config);
        $report['stage'] = 'BOOTSTRAP';
        $step = in_array($step, ['BOOTSTRAP', 'RUNTIME_INI', 'AUTOLOAD', 'CONFIG', 'SERVICE_CHECKS'], true)
            ? $step : 'BOOTSTRAP';
        $report['bootstrap_step'] = $step;
        $report['error_code'] = match ($evidence['ini_state'] ?? null) {
            'AMBIGUOUS' => 'RUNTIME_INI_AMBIGUOUS',
            'UNREADABLE' => 'RUNTIME_INI_UNREADABLE',
            'INVALID_INI' => 'RUNTIME_INI_INVALID',
            default => self::bootstrapReason($error),
        };
        if ($report['error_code'] === 'BOOTSTRAP_NOT_READY' && $step === 'CONFIG') {
            foreach (['config/SifDatabaseCredentialBoundary.php', 'src/Service/FiscalRuntimeFlags.php'] as $file) {
                if (array_key_exists($file, $evidence['bootstrap_code_sha256'] ?? [])
                    && $evidence['bootstrap_code_sha256'][$file] === null) {
                    $report['error_code'] = 'CONFIG_DEPENDENCY_MISSING_OR_UNREADABLE';
                    break;
                }
            }
        }
        if ($step === 'SERVICE_CHECKS' && getenv('SIF_ENV') === 'production' && ($config['env'] ?? null) === 'production') {
            $report['stage'] = 'SERVICE_CHECKS';
            $report['environment_verified'] = true;
            if ($report['error_code'] === 'BOOTSTRAP_NOT_READY') $report['error_code'] = 'SERVICE_CHECK_EXCEPTION';
        }
        // If a PHP error is raised inside a known file, expose the source-code
        // line only. Never return arbitrary filenames, messages, traces or data.
        $report['failure_code_location'] = null;
        if ($error !== null && $root !== null) {
            foreach (['config/sif.php', 'config/load-runtime-secrets.php', 'src/autoload.php',
                'config/SifDatabaseCredentialBoundary.php', 'src/Service/FiscalRuntimeFlags.php',
                'scripts/comvive-production-services-readiness.php'] as $file) {
                if ($error->getFile() === $root . '/' . $file) {
                    $report['failure_code_location'] = ['file' => $file, 'line' => $error->getLine()];
                    break;
                }
            }
        }
        $report['invalid_scalar_settings'] = defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')
            ? self::invalidScalarSettings() : [];
        return $report;
    }

    /** No raw exception messages, settings, addresses or provider replies. */
    private static function check(callable $probe): bool
    {
        try { return $probe() === true; } catch (Throwable $ignored) { return false; }
    }

    private static function privateRelease(string $root): ?string
    {
        $path = realpath(trim((string) getenv('SIF_PAY_WEB_ROOT')));
        $public = realpath($root . '/public');
        if ($path === false || $public === false || !is_dir($path)
            || $path === $public || str_starts_with($path . '/', $public . '/')
            || str_starts_with($public . '/', $path . '/')) return null;
        return $path;
    }

    /** Only the canonical PAY URL, only a method that the callback rejects. */
    private static function callbackHttp(): array
    {
        $out = ['reachable' => false, 'http_status' => null, 'allow_post' => false, 'ready' => false];
        if (!function_exists('curl_init')) return $out;
        $curl = curl_init(self::CALLBACK);
        if ($curl === false) return $out;
        try {
            curl_setopt_array($curl, [
                CURLOPT_HTTPGET => true, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$out): int {
                    if (preg_match('/^Allow:\s*(.*)$/i', trim($line), $match))
                        $out['allow_post'] = in_array('POST', array_map('trim', explode(',', strtoupper($match[1]))), true);
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static fn($handle, string $bytes): int => strlen($bytes),
            ]);
            $out['reachable'] = curl_exec($curl) !== false;
            $out['http_status'] = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) ?: null;
            $out['ready'] = $out['reachable'] && $out['http_status'] === 405 && $out['allow_post'];
        } finally { curl_close($curl); }
        return $out;
    }

    private static function bankTls(): bool
    {
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false,
            'peer_name' => 'sis.redsys.es', 'SNI_enabled' => true,
        ]]);
        $stream = @stream_socket_client('tls://sis.redsys.es:443', $errno, $error, 5, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($stream)) return false;
        fclose($stream);
        return true;
    }

    /** Fixed corporate providers, TLS transport only; never authenticate. */
    private static function smtpTls(string $provider): bool
    {
        $hosts = ['WORKSPACE' => 'smtp-relay.gmail.com', 'COMVIVE' => 'formacio.prisma.cat'];
        if (!isset($hosts[$provider])) return false;
        $smtp = new \PHPMailer\PHPMailer\SMTP();
        $smtp->do_debug = 0;
        $smtp->Timeout = 5;
        $smtp->Timelimit = 5;
        try {
            return $smtp->connect($hosts[$provider], 587, 5, ['ssl' => [
                'verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false,
                'peer_name' => $hosts[$provider],
            ]]) && $smtp->hello('prisma.cat') && $smtp->getServerExt('STARTTLS') === true
                && $smtp->startTLS() && $smtp->hello('prisma.cat');
        } finally { if ($smtp->connected()) $smtp->quit(true); else $smtp->close(); }
    }

    /** Exact package bytes stay mandatory. No untrusted filenames are emitted. */
    public static function releaseDetails(?string $release): array
    {
        $out = ['status'=>'PRIVATE_ROOT_UNAVAILABLE', 'checked_files'=>0,
            'mismatch_count'=>0, 'unexpected_count'=>0];
        if ($release === null) return $out;
        try {
            $result = \Prisma\Sif\Service\PayReleaseIntegrity::inspect($release);
            $out['checked_files'] = (int)($result['checked_files'] ?? 0);
            $out['mismatch_count'] = count($result['mismatches'] ?? []);
            $out['unexpected_count'] = count($result['unexpected_files'] ?? []);
            $error = $result['error'] ?? null;
            $out['status'] = ($result['ok'] ?? false) === true ? 'READY' : (in_array($error,
                ['RELEASE_MANIFEST_MISSING','RELEASE_MANIFEST_INVALID','RELEASE_MANIFEST_EMPTY',
                    'RELEASE_MANIFEST_INVALID_PATH'], true) ? $error : 'RELEASE_BYTES_MISMATCH');
        } catch (Throwable $ignored) { $out['status'] = 'RELEASE_CHECK_FAILED'; }
        return $out;
    }

    /** Presence/shape only; no sender, host, user, password or raw exception. */
    public static function smtpRuntimeDetails(): array
    {
        $host = trim((string)getenv('SIF_SMTP_HOST'));
        $from = trim((string)getenv('SIF_SMTP_FROM_EMAIL'));
        $user = trim((string)getenv('SIF_SMTP_USERNAME'));
        $password = trim((string)getenv('SIF_SMTP_PASSWORD'));
        $reply = trim((string)(getenv('SIF_SMTP_REPLY_TO') ?: $from));
        $out = ['host_present'=>$host !== '', 'from_email_valid'=>filter_var($from, FILTER_VALIDATE_EMAIL) !== false,
            'username_present'=>$user !== '', 'password_present'=>$password !== '',
            'reply_to_valid'=>filter_var($reply, FILTER_VALIDATE_EMAIL) !== false,
            'provider'=>'UNKNOWN', 'username_domain_compatible'=>null, 'status'=>'SMTP_CHECK_FAILED'];
        try {
            require_once dirname(__DIR__) . '/src/Service/MailConfig.php';
            $domain = \Prisma\Mail\MailConfig::domain($from);
            $out['provider'] = match ($domain) {'prisma.cat'=>'WORKSPACE','formacio.prisma.cat'=>'COMVIVE',default=>'OTHER'};
            if ($out['provider'] !== 'OTHER') {
                $out['username_domain_compatible'] = ($user === '' && $out['provider'] === 'WORKSPACE')
                    || \Prisma\Mail\MailConfig::domain($user) === $domain;
            }
            $out['status'] = match (true) {
                !$out['host_present'] => 'SIF_SMTP_HOST_MISSING',
                !$out['from_email_valid'] => 'SIF_SMTP_FROM_EMAIL_INVALID',
                $out['username_domain_compatible'] === false => 'SIF_SMTP_USERNAME_INVALID',
                $out['provider'] !== 'WORKSPACE' && !$out['username_present'] => 'SIF_SMTP_USERNAME_MISSING',
                $out['provider'] !== 'WORKSPACE' && !$out['password_present'] => 'SIF_SMTP_PASSWORD_MISSING',
                !$out['reply_to_valid'] => 'SIF_SMTP_REPLY_TO_INVALID',
                !\Prisma\Sif\Service\NotificationPhpMailerTransport::runtimeSmtpConfigurationValid() => 'SMTP_EFFECTIVE_SETTINGS_INVALID',
                default => 'READY',
            };
        } catch (Throwable $ignored) { /* fixed failure code */ }
        return $out;
    }

    /** Classify only the shape/count of values; never return a parameter row. */
    public static function webProfileStatus(array $rows, string $key): string
    {
        if (count($rows) === 0) return 'PROFILE_NOT_FOUND';
        if (count($rows) !== 1) return 'MULTIPLE_ACTIVE_PROFILES';
        if (!is_string($rows[0] ?? null)) return 'PROFILE_INVALID';
        return \Prisma\Mail\MailConfig::parameterProfile($rows[0], $key) === null ? 'PROFILE_INVALID' : 'READY';
    }

    /** Existing dated WEB profiles through configured PAY reader only. */
    private static function webProfiles(array $config): array
    {
        $statuses = array_fill_keys([
            'autentificacioPagament', 'autentificacioInscripcio',
            'autentificacioInscripcioCopiaInscripcionsFormacio', 'autentificacioSecretaria',
        ], 'NOT_CHECKED');
        $state = 'WEB_READER_UNAVAILABLE';
        $db = null;
        $started = false;
        try {
            require_once dirname(__DIR__) . '/config/SifDatabaseCredentialBoundary.php';
            require_once dirname(__DIR__) . '/src/Service/MailConfig.php';
            $expected = \SifDatabaseCredentialBoundary::configuredDatabase($config, 'legacy_db');
            $db = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
            $state = 'WEB_READER_IDENTITY_OR_TRANSACTION_INVALID';
            if ($db->query('SELECT DATABASE()')->fetchColumn() === $expected && !$db->inTransaction()
                && $db->exec('START TRANSACTION READ ONLY') !== false) {
                $started = true;
                $state = 'WEB_PARAMS_QUERY_FAILED';
                $stmt = $db->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                    AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2');
                if ($stmt instanceof PDOStatement) {
                    $state = 'READY';
                    foreach (array_keys($statuses) as $key) {
                        $statuses[$key] = 'PROFILE_QUERY_FAILED';
                        try {
                            if ($stmt->execute([$key])) {
                                $statuses[$key] = self::webProfileStatus($stmt->fetchAll(PDO::FETCH_COLUMN), $key);
                            }
                        } catch (Throwable $ignored) { /* fixed code */ }
                        finally { $stmt->closeCursor(); }
                    }
                }
            }
        } catch (Throwable $ignored) { /* fixed state, never PDO error */ }
        finally {
            if ($started && $db instanceof PDO) {
                try {
                    $closed = $db->inTransaction() ? $db->rollBack() : $db->exec('ROLLBACK') !== false;
                    if (!$closed) $state = 'WEB_READ_TRANSACTION_CLOSE_FAILED';
                } catch (Throwable $ignored) { $state = 'WEB_READ_TRANSACTION_CLOSE_FAILED'; }
            }
        }
        return ['reader_status'=>$state, 'profile_status'=>$statuses,
            'ready'=>array_map(static fn(string $status): bool => $state === 'READY' && $status === 'READY', $statuses)];
    }

    /** Check the runtime-selected tFPDF paths and PHP prerequisites without rendering. */
    public static function pdfDependencyDetails(array $documents): array
    {
        $fontDir = rtrim((string)($documents['tfpdf_font_directory'] ?? ''), '/\\');
        $library = (string)($documents['tfpdf_library'] ?? '');
        $readable = static fn(string $path): bool => $path !== '' && is_file($path) && is_readable($path);
        return ['tfpdf_library_readable'=>$readable($library),
            'ttfonts_readable'=>$fontDir !== '' && $readable($fontDir . '/ttfonts.php'),
            'dejavu_regular_readable'=>$fontDir !== '' && $readable($fontDir . '/DejaVuSans.ttf'),
            'dejavu_bold_readable'=>$fontDir !== '' && $readable($fontDir . '/DejaVuSans-Bold.ttf'),
            'dom_extension'=>class_exists('DOMDocument'),
            'mbstring_extension'=>function_exists('mb_strlen') && function_exists('mb_substr'),
            'zlib_extension'=>function_exists('gzcompress')];
    }

    public static function inspect(string $root, array $config, ?array $evidence = null): array
    {
        $report = self::reportBase($evidence ?? self::bootstrapEvidence($root), $config);
        if (getenv('SIF_ENV') !== 'production') {
            $report['error_code'] = ($report['environment']['ini_environment'] ?? '') === 'production'
                ? 'RUNTIME_INI_ENVIRONMENT_NOT_APPLIED'
                : (self::environmentLabel(getenv('SIF_ENV')) === 'UNSET'
                    ? 'RUNTIME_ENVIRONMENT_MISSING' : 'RUNTIME_ENVIRONMENT_NOT_PRODUCTION');
            return $report;
        }
        if (($config['env'] ?? null) !== 'production') {
            $report['error_code'] = 'CONFIG_ENVIRONMENT_MISMATCH';
            return $report;
        }
        $report['environment_verified'] = true;
        $report['stage'] = 'SERVICE_CHECKS';

        foreach ([
            'public/api/redsys/callback.php', 'scripts/process-course-notification-outbox.php',
            'src/Service/PrismaBrandedTfpdfInvoiceLayout.php', 'src/Service/TfpdfPdfEngine.php',
        ] as $file) {
            $report['source_sha256'][$file] = is_file($root . '/' . $file)
                ? hash_file('sha256', $root . '/' . $file) : null;
        }
        $release = self::privateRelease($root);
        $report['release']['private_checkout_root_ready'] = $release !== null;
        $report['release']['integrity_details'] = self::releaseDetails($release);
        $report['release']['integrity_ok'] = $report['release']['integrity_details']['status'] === 'READY';
        if ($release !== null) {
            foreach (['pagina_efectuar_pagament_automatic.php', 'pagina_efectuar_pagament_grup_automatic.php',
                'pagina_pagament_receptor.php', 'pagina_efectuar_pagament_regal_sif.php', 'release-manifest.json'] as $file) {
                $report['source_sha256']['checkout-release/' . $file] = is_file($release . '/' . $file)
                    ? hash_file('sha256', $release . '/' . $file) : null;
            }
        }

        $redsys = &$report['redsys'];
        $redsys['callback_file_present'] = is_file($root . '/public/api/redsys/callback.php')
            && is_readable($root . '/public/api/redsys/callback.php');
        $redsys['canonical_merchant'] = preg_match('/^[0-9]{1,12}$/D', trim((string) getenv('SIF_REDSYS_MERCHANT_CODE'))) === 1
            && trim((string) getenv('SIF_REDSYS_MERCHANT_CODE')) === (string) ($config['redsys']['merchant_code'] ?? '');
        $redsys['canonical_terminal'] = preg_match('/^[0-9]{1,3}$/D', trim((string) getenv('SIF_REDSYS_TERMINAL'))) === 1;
        $key = trim((string) getenv('SIF_REDSYS_MERCHANT_KEY'));
        $redsys['canonical_key_present'] = $key !== '' && !str_contains($key, '<')
            && hash_equals($key, (string) ($config['redsys']['merchant_key'] ?? ''));
        $redsys['canonical_gateway_callback'] = $release !== null && self::check(static function () use ($release): bool {
            require_once $release . '/inc/PrismaPayUrls.php';
            require_once $release . '/inc/CourseRedsysGatewayGuard.php';
            return CourseRedsysGatewayGuard::fromEnvironment() === CourseRedsysGatewayGuard::LIVE_URL
                && PrismaPayUrls::assertSignedRedsysCallbackUrl(trim((string) getenv('SIF_REDSYS_CALLBACK_URL'))) === self::CALLBACK
                && strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST'))) === 'pay.prisma.cat';
        });
        $redsys['v1_crypto_ready'] = $release !== null && $redsys['canonical_key_present']
            && self::check(static function () use ($release, $key): bool {
                require_once $release . '/inc/RecipientScopedGateway.php';
                RecipientScopedGateway::assertCryptoReady($key); return true;
            });
        $redsys['v2_crypto_ready'] = $redsys['canonical_key_present'] && function_exists('openssl_get_cipher_methods')
            && in_array('aes-128-cbc', array_map('strtolower', openssl_get_cipher_methods()), true);
        $redsys['callback_http'] = self::callbackHttp();
        $redsys['bank_tls_only'] = self::check(static fn(): bool => self::bankTls());

        $smtp = &$report['smtp'];
        $smtp['phpmailer_tls_ready'] = self::check(static function () use ($root): bool {
            foreach (['Exception.php', 'SMTP.php', 'PHPMailer.php'] as $name) {
                $source = $root . '/vendor/phpmailer/src/' . $name;
                if (!is_file($source) || !is_readable($source)) return false;
                require_once $source;
            }
            return class_exists(\PHPMailer\PHPMailer\PHPMailer::class)
                && class_exists(\PHPMailer\PHPMailer\SMTP::class)
                && in_array('tls', stream_get_transports(), true);
        });
        $smtp['course_outbox_consumer_present'] = is_file($root . '/scripts/process-course-notification-outbox.php')
            && is_readable($root . '/scripts/process-course-notification-outbox.php');
        $smtp['runtime_configuration_details'] = self::smtpRuntimeDetails();
        $smtp['runtime_configuration_ready'] = $smtp['runtime_configuration_details']['status'] === 'READY';
        $profiles = self::webProfiles($config);
        $smtp['web_reader_status'] = $profiles['reader_status'];
        $smtp['web_profile_status'] = $profiles['profile_status'];
        $smtp['web_profiles_from_configured_reader'] = $profiles['ready'];
        $smtp['workspace_starttls'] = $smtp['phpmailer_tls_ready'] && self::check(static fn(): bool => self::smtpTls('WORKSPACE'));
        $smtp['comvive_starttls'] = $smtp['phpmailer_tls_ready'] && self::check(static fn(): bool => self::smtpTls('COMVIVE'));
        $smtp['authentication_or_delivery_verified'] = false;

        $pdf = &$report['pdf'];
        $documents = $config['documents'] ?? [];
        $pdf['dependencies'] = self::pdfDependencyDetails($documents);
        $pdf['configured_engine'] = in_array($documents['pdf_engine'] ?? '', ['tfpdf','dompdf','auto'], true)
            ? $documents['pdf_engine'] : 'UNKNOWN';
        $pdf['engine_preflight_ready'] = self::check(static function () use ($documents, &$pdf): bool {
            $engine = \Prisma\Sif\Service\PdfEngineFactory::forFiscalDocuments($documents);
            $pdf['effective_engine'] = $engine instanceof \Prisma\Sif\Service\TfpdfPdfEngine ? 'tfpdf' : 'dompdf';
            return true;
        });
        $pdf['private_logo_readable'] = is_readable($root . '/resources/branding/logo_prisma_sense_subtitol.png');
        $pdf['roboto_regular_readable'] = is_readable($root . '/private/assets/fonts/Roboto-Regular.ttf');
        $pdf['roboto_bold_readable'] = is_readable($root . '/private/assets/fonts/Roboto-Bold.ttf');
        $pdf['private_document_root_ready'] = self::check(static function () use ($root, $documents): bool {
            new \Prisma\Sif\Service\PrivateDocumentWriter((string)($documents['root'] ?? ''),
                (int)($documents['max_bytes'] ?? 20971520), $root . '/public');
            return true;
        });
        $report['ok'] = $report['release']['integrity_ok']
            && !in_array(false, array_intersect_key($redsys, array_flip(['callback_file_present','canonical_merchant',
                'canonical_terminal','canonical_key_present','canonical_gateway_callback','v1_crypto_ready','v2_crypto_ready','bank_tls_only'])), true)
            && $redsys['callback_http']['ready']
            && $smtp['phpmailer_tls_ready'] && $smtp['course_outbox_consumer_present'] && $smtp['runtime_configuration_ready']
            && !in_array(false, $smtp['web_profiles_from_configured_reader'], true)
            && $smtp['workspace_starttls'] && $smtp['comvive_starttls']
            && $pdf['engine_preflight_ready'] && $pdf['private_document_root_ready'];
        $report['stage'] = 'COMPLETE';
        return $report;
    }

    /** Atomic private report (the ONLY disk write), fallback to existing private root. */
    public static function save(string $root, array $report): string
    {
        $private = $root . '/private';
        if (!is_dir($private) || realpath($private) !== $private || is_link($private)) return 'NONE';
        foreach ([$private . '/logs' => 'PRIVATE_LOGS', $private => 'PRIVATE_ROOT'] as $dir => $label) {
            if ($dir !== $private && !is_dir($dir)) @mkdir($dir, 0700);
            $target = $dir . '/' . self::NAME;
            if (!is_dir($dir) || realpath($dir) !== $dir || is_link($dir) || is_link($target) || !is_writable($dir)) continue;
            $temp = null;
            try {
                $report['report_written_to'] = $label;
                $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
                $temp = $dir . '/.production-services-' . bin2hex(random_bytes(8));
                $handle = @fopen($temp, 'x');
                if ($handle === false) continue;
                try {
                    if (!@chmod($temp, 0600) || @fwrite($handle, $json) !== strlen($json) || !@fflush($handle)) continue;
                } finally { fclose($handle); }
                if (@rename($temp, $target)) return $label;
            } catch (Throwable $ignored) {
            } finally { if ($temp !== null && is_file($temp)) @unlink($temp); }
        }
        return 'NONE';
    }

    public static function emit(string $root, array $report): int
    {
        $report['report_written_to'] = self::save($root, $report);
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
        return ($report['ok'] ?? false) && $report['report_written_to'] !== 'NONE' ? 0 : 1;
    }
}

if (!defined('PRISMA_PRODUCTION_SERVICES_TEST_IMPORT')) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    $root = dirname(__DIR__);
    $reported = false;
    $bufferLevel = ob_get_level();
    ob_start();
    $evidence = [];
    $config = null;
    $step = 'RUNTIME_INI';
    register_shutdown_function(static function () use ($root, &$reported, &$evidence, &$step, &$config, $bufferLevel): void {
        if ($reported) return;
        while (ob_get_level() > $bufferLevel) ob_end_clean();
        ProductionServicesReadiness::emit($root, ProductionServicesReadiness::bootstrapFailure($evidence, null, $step,
            is_array($config) ? $config : null, $root));
    });
    try {
        $evidence = ProductionServicesReadiness::bootstrapEvidence($root);
        if (in_array($evidence['ini_state'], ['INVALID_INI', 'AMBIGUOUS', 'UNREADABLE'], true)) {
            throw new RuntimeException('Runtime INI unavailable');
        }
        if (PHP_VERSION_ID < 80200) throw new RuntimeException('Runtime PHP too old');
        $step = 'AUTOLOAD';
        require_once $root . '/src/autoload.php';
        $step = 'CONFIG';
        $config = require $root . '/config/sif.php';
        if (!is_array($config)) throw new RuntimeException('Unexpected configuration');
        $step = 'SERVICE_CHECKS';
        $report = ProductionServicesReadiness::inspect($root, $config, $evidence);
    } catch (Throwable $error) {
        $report = ProductionServicesReadiness::bootstrapFailure($evidence, $error, $step,
            is_array($config) ? $config : null, $root);
    }
    while (ob_get_level() > $bufferLevel) ob_end_clean();
    $reported = true;
    exit(ProductionServicesReadiness::emit($root, $report));
}
