<?php
declare(strict_types=1);

// Default: canonical WEB checkout. --runtime also verifies a generated WEB
// htdocs or PAY's private flat checkout without executing application endpoints.
if (count($argv) > 2 || (isset($argv[1]) && !str_starts_with($argv[1], '--runtime='))) {
    throw new InvalidArgumentException('Usage: php release_dependency_runtime_test.php [--runtime=<root>]');
}
$runtimeRoot = realpath(isset($argv[1]) ? substr($argv[1], strlen('--runtime=')) : dirname(__DIR__));
if ($runtimeRoot === false || !is_dir($runtimeRoot)) {
    throw new InvalidArgumentException('Runtime directory not found');
}
$runtimeApp = is_file($runtimeRoot . '/app/PrismaWebLayout.php') ? $runtimeRoot . '/app' : $runtimeRoot;
// Path resolution must survive invocation from outside the web checkout.
chdir(sys_get_temp_dir());
require_once $runtimeApp . '/PrismaWebLayout.php';
require PrismaWebLayout::path('inc/WebDatabaseConfig.php');
require PrismaWebLayout::path('ConnexioBBDD.php');
require PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require PrismaWebLayout::path('PHPMailerAutoload.php');
require PrismaWebLayout::path('regal/dompdf/autoload.inc.php');

function check(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
function rejects(callable $fn): void {
    try { $fn(); } catch (RuntimeException $error) {
        check($error->getMessage() === 'WEB_DATABASE_CONFIGURATION_INVALID', 'No secret details in config errors');
        return;
    }
    throw new RuntimeException('Unsafe database configuration accepted');
}

// Configuration only: neither adapter opens a connection in its constructor.
putenv('SIF_ENV=development'); putenv('WEB_DB_HOST=127.0.0.1'); putenv('WEB_DB_NAME=web_dev');
putenv('WEB_DB_USER=synthetic'); putenv('WEB_DB_PASSWORD=synthetic-only'); putenv('WEB_DB_PORT=3311');
foreach ([new ConnexioBBDD(), new ConnexioBBDDSTMT()] as $adapter) {
    check($adapter->nomBD === 'web_dev' && $adapter->port === 3311, 'Both adapters use explicit DEV configuration');
}
putenv('WEB_DB_NAME=gestio'); rejects(fn () => new ConnexioBBDDSTMT());
putenv('WEB_DB_NAME=web_dev'); putenv('WEB_DB_PORT=0'); rejects(fn () => WebDatabaseConfig::read());
putenv('WEB_DB_PORT=3306'); putenv('SIF_ENV=unknown'); rejects(fn () => WebDatabaseConfig::read());
putenv('SIF_ENV=preproduction'); putenv('WEB_DB_NAME=web_pre');
check(WebDatabaseConfig::read()['name'] === 'web_pre', 'PRE mapping');
putenv('SIF_ENV=test'); putenv('WEB_DB_NAME=sif_legacy_test_release');
check(WebDatabaseConfig::read()['name'] === 'sif_legacy_test_release', 'Isolated local test fixture mapping');
putenv('WEB_DB_HOST=remote.invalid'); rejects(fn () => WebDatabaseConfig::read());

// Real message preparation, without send(), SMTP sockets or mail().
$mail = new PHPMailer(true);
$mail->setFrom('sender@example.invalid', 'Synthetic sender');
$mail->addAddress('recipient@example.invalid');
$mail->Subject = 'DEV dependency test'; $mail->isHTML(true); $mail->Body = '<p>Synthetic message</p>';
check($mail->preSend(), 'PHPMailer MIME preparation');
check(str_contains($mail->getSentMIMEMessage(), 'Synthetic message'), 'Actual MIME body');
check(PHPMailer::VERSION === '7.1.1', 'Pinned PHPMailer version');
check((new ReflectionClass(PHPMailer::class))->getFileName() ===
    realpath(PrismaWebLayout::path('vendor/phpmailer/src/PHPMailer.php')),
    'PHPMailer resolves exclusively from the private vendor tree');

// Real, non-fiscal coupon-library render. No invoice, remote resource or persisted PDF.
check((new ReflectionClass(\Dompdf\Dompdf::class))->getFileName() ===
    realpath(dirname(PrismaWebLayout::path('regal/dompdf/autoload.inc.php')) . '/vendor/dompdf/dompdf/src/Dompdf.php'),
    'Dompdf Composer loader resolves from relocated private vendor tree');
$options = new \Dompdf\Options();
$options->setIsRemoteEnabled(false); $options->setIsPhpEnabled(false);
$options->setTempDir(sys_get_temp_dir()); $options->setFontCache(sys_get_temp_dir());
$pdf = new \Dompdf\Dompdf($options);
$pdf->loadHtml('<html><body><p>Synthetic dependency test</p></body></html>');
$pdf->render(); check(str_starts_with($pdf->output(), '%PDF-'), 'Dompdf produces actual PDF bytes');

// Optional external discount check never contacts its live provider in default DEV configuration.
putenv('WEB_CARNET_JOVE_ENABLED=0'); $doc = 'SYNTHETIC';
require PrismaWebLayout::path('inc/buscarAlumneCarnetJove.php');
check($carnetJove === false, 'External provider disabled by default');
echo 'WEB release runtime (' . ($runtimeApp === $runtimeRoot ? 'flat PAY private' : 'public/app/vendor') . "): DB configuration guards, both adapters, MIME, PDF and disabled external provider PASS\n";
