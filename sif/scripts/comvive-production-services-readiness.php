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
    private const CALLBACK = 'https://pay.prisma.cat/api/redsys/callback.php';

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

    /** Existing dated WEB profiles through the configured PAY reader only.
     * Return readiness by fixed profile code, not VALOR, password or address. */
    private static function webProfiles(array $config): array
    {
        $profiles = array_fill_keys([
            'autentificacioPagament', 'autentificacioInscripcio',
            'autentificacioInscripcioCopiaInscripcionsFormacio', 'autentificacioSecretaria',
        ], false);
        $db = null;
        try {
            require_once dirname(__DIR__) . '/config/SifDatabaseCredentialBoundary.php';
            require_once dirname(__DIR__) . '/src/Service/MailConfig.php';
            $expected = \SifDatabaseCredentialBoundary::configuredDatabase($config, 'legacy_db');
            $db = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
            if ($db->query('SELECT DATABASE()')->fetchColumn() !== $expected || $db->inTransaction()
                || $db->exec('START TRANSACTION READ ONLY') === false) return $profiles;
            $stmt = $db->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2');
            foreach (array_keys($profiles) as $key) {
                try {
                    if (!$stmt->execute([$key])) continue;
                    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    $profiles[$key] = count($rows) === 1 && is_string($rows[0])
                        && \Prisma\Mail\MailConfig::parameterProfile($rows[0], $key) !== null;
                } finally { $stmt->closeCursor(); }
            }
        } catch (Throwable $ignored) {
            // Profile checks not completed remain false.
        } finally { if ($db instanceof PDO) { try { if ($db->inTransaction()) $db->rollBack(); } catch (Throwable $ignored) {} } }
        return $profiles;
    }

    public static function inspect(string $root, array $config): array
    {
        $report = [
            'scope' => 'PAY_PROD_SERVICES_READINESS_V1', 'timestamp_utc' => gmdate('c'),
            'ok' => false, 'production_authorized' => false, 'environment_verified' => false,
            'source_sha256' => [], 'release' => [], 'redsys' => [], 'smtp' => [], 'pdf' => [],
            'limits' => ['NO_PAYMENT', 'NO_SMTP_AUTH_OR_MESSAGE', 'NO_PDF_GENERATION',
                'NO_FISCAL_OR_COMMERCIAL_WRITE', 'NO_FLAG_CHANGE', 'NO_CUTOVER_AUTHORIZATION'],
        ];
        if (($config['env'] ?? null) !== 'production' || getenv('SIF_ENV') !== 'production') return $report;
        $report['environment_verified'] = true;

        foreach ([
            'public/api/redsys/callback.php', 'scripts/process-course-notification-outbox.php',
            'src/Service/PrismaBrandedTfpdfInvoiceLayout.php', 'src/Service/TfpdfPdfEngine.php',
        ] as $file) {
            $report['source_sha256'][$file] = is_file($root . '/' . $file)
                ? hash_file('sha256', $root . '/' . $file) : null;
        }
        $release = self::privateRelease($root);
        $report['release']['private_checkout_root_ready'] = $release !== null;
        $report['release']['integrity_ok'] = $release !== null && self::check(static function () use ($release): bool {
            return \Prisma\Sif\Service\PayReleaseIntegrity::inspect($release)['ok'] === true;
        });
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
        $smtp['runtime_configuration_ready'] = self::check(static fn(): bool =>
            \Prisma\Sif\Service\NotificationPhpMailerTransport::runtimeSmtpConfigurationValid());
        $smtp['web_profiles_from_configured_reader'] = self::webProfiles($config);
        $smtp['workspace_starttls'] = $smtp['phpmailer_tls_ready'] && self::check(static fn(): bool => self::smtpTls('WORKSPACE'));
        $smtp['comvive_starttls'] = $smtp['phpmailer_tls_ready'] && self::check(static fn(): bool => self::smtpTls('COMVIVE'));
        $smtp['authentication_or_delivery_verified'] = false;

        $pdf = &$report['pdf'];
        $documents = $config['documents'] ?? [];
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
            && $smtp['phpmailer_tls_ready'] && $smtp['runtime_configuration_ready']
            && !in_array(false, $smtp['web_profiles_from_configured_reader'], true)
            && $smtp['workspace_starttls'] && $smtp['comvive_starttls']
            && $pdf['engine_preflight_ready'] && $pdf['private_document_root_ready'];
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
    $fallback = ['scope'=>'PAY_PROD_SERVICES_READINESS_V1', 'timestamp_utc'=>gmdate('c'),
        'ok'=>false, 'production_authorized'=>false, 'error_code'=>'BOOTSTRAP_NOT_READY'];
    register_shutdown_function(static function () use ($root, &$reported, $fallback, $bufferLevel): void {
        if ($reported) return;
        while (ob_get_level() > $bufferLevel) ob_end_clean();
        ProductionServicesReadiness::emit($root, $fallback);
    });
    try {
        if (PHP_VERSION_ID < 80200) throw new RuntimeException('Runtime PHP too old');
        require_once $root . '/src/autoload.php';
        $config = require $root . '/config/sif.php';
        $report = ProductionServicesReadiness::inspect($root, $config);
    } catch (Throwable $ignored) { $report = $fallback; }
    while (ob_get_level() > $bufferLevel) ob_end_clean();
    $reported = true;
    exit(ProductionServicesReadiness::emit($root, $report));
}
