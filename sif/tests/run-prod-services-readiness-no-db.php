<?php
declare(strict_types=1);
// No network/DB/PDF: exercise the PROD refusal, safe report and wiring.
define('PRISMA_PRODUCTION_SERVICES_TEST_IMPORT', true);
require dirname(__DIR__) . '/scripts/comvive-production-services-readiness.php';
$root = dirname(__DIR__);
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    echo "PASS $label\n";
}
putenv('SIF_ENV=development');
$denied = ProductionServicesReadiness::inspect($root, ['env' => 'production']);
check($denied['environment_verified'] === false && $denied['ok'] === false
    && $denied['redsys'] === [] && $denied['smtp'] === [] && $denied['pdf'] === [], 'non-PROD cannot probe providers');
putenv('SIF_ENV=production');
$denied = ProductionServicesReadiness::inspect($root, ['env' => 'preproduction']);
check($denied['environment_verified'] === false, 'config/runtime mismatch cannot probe providers');
$tmp = sys_get_temp_dir() . '/prod-services-test-' . bin2hex(random_bytes(5));
mkdir($tmp, 0700); mkdir($tmp . '/private', 0700);
try {
    check(ProductionServicesReadiness::save($tmp, $denied) === 'PRIVATE_LOGS', 'private report created');
    $path = $tmp . '/private/logs/production-services-readiness-last.json';
    $report = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    check($report['production_authorized'] === false && $report['report_written_to'] === 'PRIVATE_LOGS', 'report is not cutover authorization');
    check((fileperms($path) & 0777) === 0600, 'report permission 0600');
    unlink($path);
    // A symlink target must not be opened or overwritten; fall back privately.
    file_put_contents($tmp . '/sentinel', 'untouched');
    symlink($tmp . '/sentinel', $path);
    check(ProductionServicesReadiness::save($tmp, $denied) === 'PRIVATE_ROOT'
        && file_get_contents($tmp . '/sentinel') === 'untouched', 'no symlink report overwrite');
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isLink() || $item->isFile()) unlink($item->getPathname());
        else rmdir($item->getPathname());
    }
    rmdir($tmp);
}
$source = file_get_contents($root . '/scripts/comvive-production-services-readiness.php');
check(str_contains($source, 'CURLOPT_HTTPGET => true') && str_contains($source, 'CURLOPT_FOLLOWLOCATION => false')
    && str_contains($source, "http_status'] === 405") && !str_contains($source, 'CURLOPT_POST'), 'callback rejects safe GET only');
check(str_contains($source, "tls://sis.redsys.es:443") && str_contains($source, 'verify_peer_name')
    && !preg_match('/->(?:authenticate|mail|recipient|data|send)\s*\(/i', $source), 'bank TLS and SMTP STARTTLS have no delivery commands');
check(str_contains($source, 'START TRANSACTION READ ONLY') && str_contains($source, '->rollBack()')
    && !preg_match('/->(?:issueInvoice|registerPayment|renderHtml|processNext|claim)\s*\(/', $source), 'read-only WEB profile, no invoice/PDF/job generation');
$manifest = json_decode(file_get_contents($root . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
check(count(array_filter($manifest['sifFiles'], static fn($f) => $f === 'scripts/comvive-production-services-readiness.php')) === 1,
    'diagnostic deployed exactly once');
