<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TfpdfPdfEngine;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\PostPaymentCronResultRecorder;

function check(bool $valid, string $label): void
{
    if (!$valid) throw new RuntimeException($label);
}

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/fac036-runtime-' . bin2hex(random_bytes(6));
if (!mkdir($tmp, 0700)) throw new RuntimeException('Cannot create test directory');
try {
    // Real missing/invalid private assets, no fabricated invoice or PDF.
    $preflight = new ReflectionMethod(TfpdfPdfEngine::class, 'privateRobotoDirectory');
    $expectUnavailable = static function (string $expected) use ($preflight, $tmp): void {
        try {
            $preflight->invoke(null, $tmp);
            throw new LogicException('Invalid font installation accepted');
        } catch (SifException $e) {
            check($e->getCode() === 503 && $e->getMessage() === $expected, 'Wrong font preflight error');
        }
    };
    $expectUnavailable('Private Roboto font directory is not ready');
    mkdir($tmp . '/private/assets/fonts', 0700, true);
    $expectUnavailable('Roboto Regular/Bold TTF not deployed for fiscal PDF');
    file_put_contents($tmp . '/private/assets/fonts/Roboto-Regular.ttf', str_repeat('x', 10000));
    $expectUnavailable('Roboto TTF has an unsupported font format');

    // The real diagnostic writer must retain the safe wrapper blocker.
    mkdir($tmp . '/private/logs', 0700);
    PostPaymentCronResultRecorder::blocked($tmp, 'PDF', 'PDF_RUNTIME_CONFIG_FAILED');
    $report = json_decode((string) file_get_contents($tmp . '/private/logs/postpayment-pdf-last.json'), true, 32, JSON_THROW_ON_ERROR);
    check($report['status'] === 'BLOCKED' && $report['error_code'] === 'PDF_RUNTIME_CONFIG_FAILED', 'PDF bootstrap report lost');

    $read = static fn(string $path): string => (string) file_get_contents($root . '/' . $path);
    foreach (['run-document-worker.php', 'run-document-worker-batch.php'] as $name) {
        $worker = $read('scripts/' . $name);
        check(!str_contains($worker, 'config/load-runtime-secrets.php'), 'Duplicate runtime bootstrap');
        check(strpos($worker, 'assertConnectedSif($db)') < strpos($worker, 'new FiscalDocumentJobProcessor'), 'PDF schema gate too late');
        check(strpos($worker, 'forFiscalDocuments($documents)') < strpos($worker, 'new FiscalDocumentJobProcessor'), 'PDF preflight too late');
        check(str_contains($worker, "'PDF_RUNTIME_SETUP'"), 'PDF preflight stage missing');
    }
    $factory = $read('src/Service/PdfEngineFactory.php');
    check(str_contains($factory, '$engine->assertFiscalRuntimeReady()'), 'Factory skips private branded font preflight');
    $wrapper = $read('scripts/comvive-batch-postpayment-pdf.php');
    check(strpos($wrapper, 'PostPaymentCronResultRecorder.php') < strpos($wrapper, 'config/sif.php'), 'Recorder initialized too late');
    check(str_contains($wrapper, '$recorder::blocked($root, \'PDF\', $stage)'), 'Missing wrapper failure report');
    $smtp = $read('src/Service/NotificationPhpMailerTransport.php');
    check(str_contains($smtp, "in_array('tls', stream_get_transports(), true)"), 'OTP TLS preflight missing');
    check(str_contains($smtp, 'if ($addressAdded !== true)') && str_contains($smtp, 'if ($attachmentAdded !== true)'), 'MIME errors not enforced for all templates');
    check(str_contains($smtp, "if (\$mail->send() !== true)"), 'SMTP acceptance fence removed');
    check(NotificationPhpMailerTransport::smtpConfigurationValid([
        'host' => 'smtp-relay.gmail.com', 'port' => 587, 'security' => 'tls',
        'smtp_auth' => false, 'username' => '', 'password' => '', 'from_email' => 'example@prisma.cat',
    ]), 'Workspace relay profile rejected');
    check(!NotificationPhpMailerTransport::smtpConfigurationValid([
        'host' => 'smtp-relay.gmail.com', 'port' => 587, 'security' => 'tls',
        'smtp_auth' => true, 'username' => '', 'password' => '', 'from_email' => 'example@prisma.cat',
    ]), 'Unsafe relay profile accepted');
    echo "PASS FAC036 private PDF runtime preflight, safe report, worker guards and SMTP prerequisites/envelope guards\n";
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        if ($item->isDir()) rmdir($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($tmp);
}
