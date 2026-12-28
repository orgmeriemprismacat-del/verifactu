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
try {
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
    $stage='WEB_READ';
    require_once $root.'/app/ConnexioWeb.php';
    require_once $root.'/app/LegacyConnexioWeb.php';
    $reader=new ConnexioWeb();
    $reader->connectarBD();
    $stmt=$reader->prepareIndependent('SELECT 1');
    try { if (!$stmt->execute()) throw new RuntimeException('READ'); }
    finally { $stmt->close(); }
    echo "CERTIFICATE WEB READ: PASS\n";
    $stage='WEB_WRITER';
    $writer=new LegacyConnexioWeb('CERTIFICATE');
    $writer->connectarBD();
    $stmt=$writer->prepare('SELECT 1');
    try { if (!$stmt->execute()) throw new RuntimeException('WRITER_READ'); }
    finally { $writer->closeStmt(); }
    // With the fence requested, connectarBD() has already verified the actual
    // account and exact column grants. Without it, do not claim a grant proof.
    echo TransitionalDedicatedWebWriter::requested()
        ? "CERTIFICATE WEB WRITER: PASS (dedicated grants verified)\n"
        : "CERTIFICATE WEB WRITER: CONNECTED (fence off; write grant not verified)\n";
} catch (Throwable $e) {
    // No exception text or configuration details, even for CLI logs.
    echo "CERTIFICATE DEV READINESS: FAIL [$stage]\n";
    exit(1);
} finally {
    if ($writer instanceof LegacyConnexioWeb && $writer->connexio instanceof mysqli) $writer->desconectarBD();
    if ($reader instanceof ConnexioWeb && $reader->connexio instanceof mysqli) $reader->desconectarBD();
}
// Same real vendor/local JPEG/private cache smoke used in CI; synthetic
// document only. The runtime script has its own CLI-only gate.
require __DIR__.'/test-academic-certificate-runtime.php';
