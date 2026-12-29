<?php
declare(strict_types=1);
/** Private DEV-only readiness check: no enrollment data, no PDF issuance, no write. */
if (PHP_SAPI !== 'cli' || ($argv[1]??'') !== '--read-only-dev' || count($argv)!==2) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(2);
}
$root = dirname(__DIR__);
require_once $root.'/app/IntranetRuntimeEnvironment.php';
$stage='ENVIRONMENT';
$reader=null;
$writer=null;
$failed=false;
try {
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
    $stage='WEB_READ';
    require_once $root.'/app/ConnexioWeb.php';
    require_once $root.'/app/IntranetAcademicCertificateService.php';
    $reader=new ConnexioWeb();
    $reader->connectarBD();
    $stmt=$reader->prepareIndependent('SELECT 1');
    try { if (!$stmt->execute()) throw new RuntimeException('READ'); }
    finally { $stmt->close(); }
    echo "CERTIFICATE WEB READ: PASS\n";
    $stage='WEB_WRITER';
    $writer=IntranetAcademicCertificateService::openJournalWriter();
    $stage='WEB_WRITER_READ';
    $stmt=$writer->prepare('SELECT 1');
    try { if (!$stmt->execute()) throw new RuntimeException('WRITER_READ'); }
    finally { $writer->closeStmt(); }
    // With the fence requested, connectarBD() has already verified the actual
    // account and exact column grants. Without it, do not claim a grant proof.
    echo TransitionalDedicatedWebWriter::requested()
        ? "CERTIFICATE WEB WRITER: PASS (dedicated grants verified)\n"
        : "CERTIFICATE WEB WRITER: CONNECTED (fence off; write grant not verified)\n";
} catch (Throwable $e) {
    // Only fixed codes; no arbitrary exception text or secret.
    if ($stage==='WEB_WRITER') {
        $stage = match ($e->getMessage()) {
            'CERTIFICATE_WEB_WRITER_CONFIG' => 'WEB_WRITER_CONFIG',
            'CERTIFICATE_WEB_WRITER_CONNECT' => 'WEB_WRITER_CONNECT',
            'CERTIFICATE_WEB_WRITER_VERIFY' => 'WEB_WRITER_VERIFY',
            default => 'WEB_WRITER',
        };
    }
    echo "CERTIFICATE DEV READINESS: FAIL [$stage]\n";
    $failed=true;
} finally {
    if ($writer instanceof LegacyConnexioWeb && $writer->connexio instanceof mysqli) $writer->desconectarBD();
    if ($reader instanceof ConnexioWeb && $reader->connexio instanceof mysqli) $reader->desconectarBD();
}
if ($failed) exit(1);
// Same real vendor/local JPEG/private cache smoke used in CI; synthetic
// document only. The runtime script has its own CLI-only gate.
require __DIR__.'/test-academic-certificate-runtime.php';
