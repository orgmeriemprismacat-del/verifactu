<?php
declare(strict_types=1);

// Private CLI: inspect by default. Never registers/retries a payment.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$invoice = $argv[1] ?? '';
$list = $invoice === '--list';
$after = '';
if ($list && isset($argv[2]) && str_starts_with($argv[2], '--after=')) $after = substr($argv[2], 8);
$apply = ($argv[2] ?? '') === '--apply';
$uuidPattern = '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di';
if (count($argv) > 3 || ($list
        ? (isset($argv[2]) && ($after === '' || preg_match($uuidPattern, $after) !== 1))
        : ((isset($argv[2]) && !$apply) || preg_match($uuidPattern, $invoice) !== 1))) {
    fwrite(STDERR, "Usage: php sif/scripts/recover-uc002-web-payment.php UUID_FACTURA [--apply] | --list [--after=UUID_FACTURA]\n");
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\OrdinaryEnrollmentPaymentProjection;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    if ($list) {
        // Durable discovery is the committed source ledger, including a crash
        // before the HTTP acknowledgement/postcommit consumer. No timestamp
        // cutoff, lossy checkpoint or PENDING queue row is needed for recovery.
        $stmt = $sif->prepare("SELECT DISTINCT pa.UUID_FACTURA
            FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA > ? AND pt.ESTAT = 'CONFIRMED' AND pt.TIPUS_MOVIMENT = 'CHARGE'
              AND pt.SOURCE_CHANNEL = 'INTRANET' AND pt.METODE IN ('MANUAL','TRANSFERENCIA')
            ORDER BY pa.UUID_FACTURA LIMIT 101");
        $stmt->execute([$after]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > 100;
        $rows = array_slice($rows, 0, 100);
        echo json_encode(['ok' => true, 'status' => 'INSPECT_ONLY', 'invoices' => $rows,
            'has_more' => $hasMore, 'next_after' => $hasMore ? $rows[99]['UUID_FACTURA'] : null,
            'projection_verified' => false]), PHP_EOL;
        exit(0);
    }
    $stmt = $sif->prepare("SELECT pt.UUID_PAYMENT, pa.IMPORT_ASSIGNAT, pt.DATA_MOVIMENT
        FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
        WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED' AND pt.TIPUS_MOVIMENT = 'CHARGE'
          AND pt.SOURCE_CHANNEL = 'INTRANET' AND pt.METODE IN ('MANUAL','TRANSFERENCIA') ORDER BY pt.UUID_PAYMENT");
    $stmt->execute([$invoice]);
    $receipts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($receipts === []) throw new RuntimeException('UC002_CONFIRMED_RECEIPT_NOT_FOUND');
    if (!$apply) {
        echo json_encode(['ok' => true, 'status' => 'INSPECT_ONLY', 'uuid_factura' => $invoice,
            'confirmed_receipts' => $receipts, 'projection_verified' => false, 'retry_payment' => false]), PHP_EOL;
        exit(0);
    }
    if (getenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED') !== '1') throw new RuntimeException('UC002_PROJECTION_DISABLED');
    $writer = Uc002WebPaymentProjectionRuntime::writerConfig($config);
    $web = ConnectionFactory::makeLegacy($writer);
    $result = (new OrdinaryEnrollmentPaymentProjection())->sync($sif, $web, $invoice);
    echo json_encode($result + ['status' => 'PROJECTED', 'retry_payment' => false]), PHP_EOL;
} catch (Throwable) {
    echo json_encode(['ok' => false, 'status' => 'PENDING_OR_REVIEW', 'uuid_factura' => $invoice,
        'code' => 'UC002_WEB_PROJECTION_NOT_VERIFIED', 'retry_payment' => false]), PHP_EOL;
    exit(1);
}
