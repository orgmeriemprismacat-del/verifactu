<?php
declare(strict_types=1);
// CLI QA only. No database, credentials, SMTP, HTTP or application bootstrap.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (count($argv) > 2 || (count($argv) === 2 && $argv[1] !== '--pdf')) {
    fwrite(STDERR, "Usage: php check-php85-runtime-dependencies.php [--pdf]\n");
    exit(2);
}
$root = dirname(__DIR__);
$required = ['curl', 'mysqli', 'pdo_mysql', 'openssl', 'fileinfo', 'mbstring', 'dom', 'session'];
$optional = ['gd', 'zip', 'intl', 'xml', 'simplexml'];
$extensions = [];
$missing = [];
foreach (array_merge($required, $optional) as $extension) {
    $extensions[$extension] = extension_loaded($extension);
    if (!$extensions[$extension] && in_array($extension, $required, true)) $missing[] = $extension;
}
$phpSupported = PHP_VERSION_ID >= 80400 && PHP_VERSION_ID < 80600;
$relative = 'private/vendor/dompdf/autoload.inc.php';
$loader = $root . '/' . $relative;
$vendor = realpath($root . '/private/vendor');
$resolved = realpath($loader);
$public = realpath($root . '/public');
$present = $vendor !== false && $resolved !== false && is_file($resolved)
    && is_readable($resolved) && !is_link($loader)
    && str_starts_with($resolved, $vendor . DIRECTORY_SEPARATOR)
    && ($public === false || !str_starts_with($resolved, $public . DIRECTORY_SEPARATOR));
$pdf = $present ? 'PRESENT_NOT_TESTED' : 'NOT_FOUND_AT_CANDIDATE_PATH';
$pdfRequested = in_array('--pdf', $argv, true);
if ($pdfRequested) {
    $pdf = 'FAIL_UNAVAILABLE';
    if ($present && $extensions['dom'] && $extensions['mbstring']) {
        $issues = 0;
        error_reporting(E_ALL);
        set_error_handler(static function (int $severity) use (&$issues): bool {
            ++$issues;
            return true;
        });
        try {
            require_once $resolved;
            $options = new \Dompdf\Options();
            $options->set('isRemoteEnabled', false);
            $options->set('isPhpEnabled', false);
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->loadHtml('<!doctype html><html><meta charset="UTF-8"><body>Prova PDF: català, ç, à, €</body></html>', 'UTF-8');
            $dompdf->render();
            $bytes = $dompdf->output();
            $pdf = is_string($bytes) && str_starts_with($bytes, '%PDF-') && strlen($bytes) > 100 && $issues === 0
                ? 'PASS_SYNTHETIC_PDF' : 'FAIL_PDF_OR_DIAGNOSTICS';
        } catch (Throwable $e) {
            $pdf = 'FAIL_RENDER_EXCEPTION';
        } finally {
            restore_error_handler();
        }
    }
}
$ok = $phpSupported && $missing === [] && (!$pdfRequested || $pdf === 'PASS_SYNTHETIC_PDF');
echo json_encode([
    'audit' => 'INTRA_PHP85_RUNTIME_DEPENDENCIES_V1',
    'php_version' => PHP_VERSION,
    'sapi' => PHP_SAPI,
    // Informational only: FPM/web configuration may differ from CLI.
    'cli_ini' => array_combine(
        ['memory_limit', 'max_execution_time', 'post_max_size', 'upload_max_filesize',
            'display_errors', 'log_errors', 'error_reporting', 'session.use_strict_mode',
            'session.use_only_cookies', 'session.cookie_httponly', 'session.cookie_secure',
            'session.cookie_samesite', 'opcache.enable', 'opcache.validate_timestamps'],
        array_map('ini_get', ['memory_limit', 'max_execution_time', 'post_max_size', 'upload_max_filesize',
            'display_errors', 'log_errors', 'error_reporting', 'session.use_strict_mode',
            'session.use_only_cookies', 'session.cookie_httponly', 'session.cookie_secure',
            'session.cookie_samesite', 'opcache.enable', 'opcache.validate_timestamps'])
    ),
    'php_84_or_85' => $phpSupported,
    'extensions' => $extensions,
    'missing_required_extensions' => $missing,
    'dompdf_candidate_loader' => $relative,
    'dompdf' => $pdf,
    'application_runtime_verified' => false,
    'safe_to_deploy' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($ok ? 0 : 1);
