<?php

declare(strict_types=1);

/**
 * Read-only per-invoice operator inspector; safe for private PAY CLI/FTP logs.
 * Does not disclose NIF, name, email, PDF, QR URL or provider responses.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 2
    || !str_starts_with($argv[1], '--uuid=')
    || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD',
        substr($argv[1], 7)) !== 1) {
    fwrite(STDERR, "Usage: php inspect-course-fiscal-invoice.php --uuid=INVOICE_UUID\n");
    exit(1);
}

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\AeatInvoiceDeliveryGate;

$uuid = strtolower(substr($argv[1], 7));
try {
    $root = dirname(__DIR__);
    require $root . '/src/autoload.php';
    require $root . '/config/load-runtime-secrets.php';
    $config = require $root . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $aeat = (new AeatInvoiceDeliveryGate())->inspect($db, $uuid);
    $stmt = $db->prepare(
        "SELECT f.ESTAT_FACTURA, f.ESTAT_AEAT,
                (SELECT dj.STATUS FROM document_job dj
                 WHERE dj.UUID_FACTURA = f.UUID_FACTURA AND dj.DOCUMENT_TYPE = 'PDF'
                 ORDER BY dj.ID DESC LIMIT 1) AS PDF_JOB_STATUS,
                (SELECT fd.ESTAT FROM factura_documents fd
                 WHERE fd.UUID_FACTURA = f.UUID_FACTURA AND fd.TIPUS = 'PDF'
                 ORDER BY fd.ID DESC LIMIT 1) AS PDF_STATUS,
                (SELECT n.STATUS FROM notification_outbox n
                 WHERE n.IDEMPOTENCY_KEY = CONCAT('COURSE_FISCAL_INVOICE|FACTURA:', f.UUID_FACTURA)
                 LIMIT 1) AS FISCAL_MAIL_STATUS,
                (SELECT n.STATUS FROM notification_outbox n
                 WHERE n.TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED' AND n.UUID_FACTURA = f.UUID_FACTURA
                 ORDER BY n.ID ASC LIMIT 1) AS RECEIPT_MAIL_STATUS,
                (SELECT COUNT(*) FROM notification_outbox n
                 WHERE n.TEMPLATE_CODE = 'UC049_FISCAL_INVOICE' AND n.UUID_FACTURA = f.UUID_FACTURA
                ) AS MANUAL_FISCAL_MAIL_COUNT
         FROM factura f WHERE f.UUID_FACTURA = ? LIMIT 1"
    );
    if (!$stmt || $stmt->execute([$uuid]) !== true) throw new RuntimeException('Read failed');
    $row = $stmt->fetch(\PDO::FETCH_ASSOC);
    if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) throw new RuntimeException('Fetch failed');
    if (!is_array($row)) throw new RuntimeException('Invoice not found');
    $docReady = ($row['PDF_STATUS'] ?? '') === 'READY';
    $mail = (string) ($row['FISCAL_MAIL_STATUS'] ?? '');
    $state = $mail !== '' ? 'FISCAL_MAIL_' . $mail
        : (($row['MANUAL_FISCAL_MAIL_COUNT'] ?? 0) > 0 ? 'MANUAL_FISCAL_MAIL_FLOW'
        : (!$aeat['ready'] ? $aeat['reason'] : (!$docReady ? 'WAIT_DOCUMENT' : 'CHECK_FISCAL_RECIPIENT')));
    echo json_encode([
        'ok' => true, 'read_only' => true, 'uuid_factura' => $uuid,
        'environment' => (string) ($config['env'] ?? ''),
        'invoice_status' => (string) ($row['ESTAT_FACTURA'] ?? ''),
        'aeat_status' => (string) ($row['ESTAT_AEAT'] ?? ''),
        'aeat_delivery_gate' => $aeat,
        'pdf_job_status' => $row['PDF_JOB_STATUS'],
        'pdf_document_status' => $row['PDF_STATUS'],
        'receipt_mail_status' => $row['RECEIPT_MAIL_STATUS'],
        'fiscal_mail_status' => $row['FISCAL_MAIL_STATUS'],
        'manual_fiscal_mail_exists' => (int) $row['MANUAL_FISCAL_MAIL_COUNT'] > 0,
        'next_action_state' => $state,
        'auto_enqueue_enabled' => getenv('SIF_COURSE_FISCAL_INVOICE_AUTO_ENQUEUE') === '1',
        'smtp_enabled' => getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1',
        'qr_cotejo_verified' => false, // requires independent AEAT lookup evidence
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (\Throwable $error) {
    fwrite(STDERR, "Course fiscal invoice inspection unavailable: " . $error::class . "\n");
    exit(1);
}
