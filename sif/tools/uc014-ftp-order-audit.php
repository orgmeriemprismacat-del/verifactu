<?php

declare(strict_types=1);

/**
 * UC-014 temporary read-only order audit for FTPS + HTTPS.
 * Source stays OUTSIDE public/. Manually copy to public/uc014-ftp-order-audit.php.
 * Shares private/config/uc014-ftp-preflight.token with the read-only preflight.
 * Remove BOTH public scripts and the private token after verification.
 *
 * No DML/DDL, no workers, no bank callbacks, no AEAT traffic.
 * Never returns PII, payment card details, merchant signatures or raw payloads.
 */
ini_set('display_errors', '0');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function uc014AuditRespond(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
$hostMap = [
    'pay-dev.prisma.cat' => ['env' => 'development', 'db' => 'sif_dev'],
    'pay-pre.prisma.cat' => ['env' => 'preproduction', 'db' => 'sif_pre'],
];
if (!$https || !isset($hostMap[$host])) {
    uc014AuditRespond(404, ['ok' => false, 'error' => 'NOT_FOUND']);
    return;
}

$root = realpath(dirname(__DIR__));
if ($root === false || !is_file($root . '/config/sif.php')
    || !is_file($root . '/src/autoload.php')) {
    uc014AuditRespond(404, ['ok' => false, 'error' => 'NOT_FOUND']);
    return;
}
$tokenPath = $root . '/private/config/uc014-ftp-preflight.token';
if (!is_file($tokenPath) || !is_readable($tokenPath)) {
    uc014AuditRespond(404, ['ok' => false, 'error' => 'NOT_FOUND']);
    return;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($method === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8">';
    echo '<title>UC-014 · Consulta ordre de prova</title><body>';
    echo '<h1>UC-014 · Auditoria de només lectura</h1>';
    echo '<p>No executa pagaments, callbacks ni workers. Només PAY-DEV/PAY-PRE.</p>';
    echo '<form method="post" autocomplete="off"><label>Token privat ';
    echo '<input type="password" name="token" minlength="32" maxlength="256" required></label> ';
    echo '<label>DS_ORDER de prova <input name="ds_order" maxlength="12" required></label> ';
    echo '<button type="submit">Consultar</button></form></body></html>';
    return;
}
if ($method !== 'POST') {
    uc014AuditRespond(405, ['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
    return;
}

$expectedToken = trim((string) file_get_contents($tokenPath));
$token = $_POST['token'] ?? null;
$order = $_POST['ds_order'] ?? null;
if (strlen($expectedToken) < 32 || strlen($expectedToken) > 256
    || !is_string($token) || strlen($token) > 256
    || !hash_equals($expectedToken, $token)) {
    uc014AuditRespond(403, ['ok' => false, 'error' => 'NOT_AUTHORIZED']);
    return;
}
if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
    uc014AuditRespond(422, ['ok' => false, 'error' => 'INVALID_TEST_ORDER']);
    return;
}

try {
    $config = require $root . '/config/sif.php';
    $expected = $hostMap[$host];
    if (strtolower((string) ($config['env'] ?? '')) !== $expected['env']) {
        throw new RuntimeException('Wrong environment');
    }
    $dsn = (string) ($config['db']['dsn'] ?? '');
    $databaseConfigured = null;
    if (preg_match('/(?:^|;)dbname=([A-Za-z0-9_]+)(?:;|$)/D', $dsn, $match) === 1) {
        $databaseConfigured = $match[1];
    }
    if ($databaseConfigured !== $expected['db']) {
        throw new RuntimeException('Wrong database');
    }

    require_once $root . '/src/autoload.php';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== $expected['db']) {
        throw new RuntimeException('Wrong connected database');
    }
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $db->prepare(
        'SELECT UUID_INTENT, SOURCE_TYPE, STATUS, EXPECTED_AMOUNT, CURRENCY, TERMINAL
           FROM redsys_payment_intent WHERE DS_ORDER = ? LIMIT 1'
    );
    $stmt->execute([$order]);
    $intent = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($intent)
        || !in_array((string) $intent['SOURCE_TYPE'], ['CURS', 'USOC_ALUMNE'], true)) {
        uc014AuditRespond(404, ['ok' => false, 'error' => 'TEST_COURSE_INTENT_NOT_FOUND']);
        return;
    }

    $noticeStmt = $db->prepare(
        'SELECT STATUS, SIGNATURE_VALID, RESPONSE_CODE FROM redsys_notifications
          WHERE DS_ORDER = ? LIMIT 2'
    );
    $noticeStmt->execute([$order]);
    $notices = $noticeStmt->fetchAll(PDO::FETCH_ASSOC);

    $queueStmt = $db->prepare(
        'SELECT STATUS, ATTEMPTS, UUID_FACTURA, UUID_PAYMENT
           FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 20'
    );
    $queueStmt->execute([(string) $intent['UUID_INTENT']]);
    $jobs = $queueStmt->fetchAll(PDO::FETCH_ASSOC);

    $paymentStmt = $db->prepare(
        'SELECT UUID_PAYMENT, IMPORT, ESTAT, TIPUS_MOVIMENT
           FROM payment_transaction WHERE DS_ORDER = ? ORDER BY ID LIMIT 20'
    );
    $paymentStmt->execute([$order]);
    $payments = $paymentStmt->fetchAll(PDO::FETCH_ASSOC);

    $allocationStmt = $db->prepare(
        'SELECT COUNT(*), COALESCE(SUM(IMPORT_ASSIGNAT), 0.00)
           FROM payment_allocation WHERE UUID_PAYMENT = ?'
    );
    $fundStmt = $db->prepare(
        'SELECT COUNT(*), COALESCE(SUM(IMPORT), 0.00)
           FROM enrollment_fund_movement WHERE UUID_PAYMENT = ?'
    );
    $paymentReport = [];
    foreach ($payments as $payment) {
        $uuid = (string) $payment['UUID_PAYMENT'];
        $allocationStmt->execute([$uuid]);
        $alloc = $allocationStmt->fetch(PDO::FETCH_NUM);
        $fundStmt->execute([$uuid]);
        $fund = $fundStmt->fetch(PDO::FETCH_NUM);
        $paymentReport[] = [
            'payment_ref_sha256' => hash('sha256', $uuid),
            'amount' => (string) $payment['IMPORT'],
            'status' => (string) $payment['ESTAT'],
            'movement_type' => (string) $payment['TIPUS_MOVIMENT'],
            'allocations_count' => (int) $alloc[0],
            'allocations_total' => (string) $alloc[1],
            'fund_movements_count' => (int) $fund[0],
            'fund_movements_total' => (string) $fund[1],
            'allocation_equals_charge' => (string) $alloc[1] === (string) $payment['IMPORT'],
            'funds_equal_charge' => (string) $fund[1] === (string) $payment['IMPORT'],
        ];
    }

    $invoiceStmt = $db->prepare(
        'SELECT ESTAT_COBRAMENT, ESTAT_AEAT FROM factura WHERE UUID_FACTURA = ? LIMIT 1'
    );
    $fiscalStmt = $db->prepare(
        'SELECT COUNT(*) FROM fiscal_queue WHERE UUID_FACTURA = ?'
    );
    $jobReport = [];
    foreach ($jobs as $job) {
        $invoice = null;
        $fiscalCount = 0;
        if (is_string($job['UUID_FACTURA']) && $job['UUID_FACTURA'] !== '') {
            $invoiceStmt->execute([$job['UUID_FACTURA']]);
            $found = $invoiceStmt->fetch(PDO::FETCH_ASSOC);
            $invoice = is_array($found) ? [
                'collection_state' => (string) $found['ESTAT_COBRAMENT'],
                'aeat_state' => (string) $found['ESTAT_AEAT'],
            ] : null;
            $fiscalStmt->execute([$job['UUID_FACTURA']]);
            $fiscalCount = (int) $fiscalStmt->fetchColumn();
        }
        $jobReport[] = [
            'status' => (string) $job['STATUS'],
            'attempts' => (int) $job['ATTEMPTS'],
            'invoice_present' => $invoice !== null,
            'invoice' => $invoice,
            'fiscal_queue_rows' => $fiscalCount,
            'payment_ref_present' => is_string($job['UUID_PAYMENT']) && $job['UUID_PAYMENT'] !== '',
        ];
    }

    $isReview = (string) $intent['STATUS'] === 'REVIEW'
        || in_array('REVIEW', array_column($notices, 'STATUS'), true);
    $reviewProtected = !$isReview || (count($jobs) === 0 && count($payments) === 0);
    $paymentAllocationsBalanced = count($paymentReport) > 0
        && count(array_filter($paymentReport, static fn(array $r): bool =>
            !$r['allocation_equals_charge']
        )) === 0;
    $allJobsTerminal = count($jobReport) > 0
        && count(array_filter($jobReport, static fn(array $j): bool =>
            $j['status'] !== 'PROCESSED' || !$j['invoice_present'] || !$j['payment_ref_present']
        )) === 0;
    $allFundsAttributed = count($paymentReport) > 0
        && count(array_filter($paymentReport, static fn(array $r): bool =>
            !$r['funds_equal_charge']
        )) === 0;

    uc014AuditRespond(200, [
        'ok' => true,
        'scope' => 'READ_ONLY_SIF_ORDER_INSPECTION_NOT_BANK_E2E',
        'environment' => $expected['env'],
        'order_sha256' => hash('sha256', $order),
        'intent' => [
            'source_type' => $intent['SOURCE_TYPE'],
            'status' => $intent['STATUS'],
            'amount' => (string) $intent['EXPECTED_AMOUNT'],
            'currency' => $intent['CURRENCY'],
            'terminal' => $intent['TERMINAL'],
        ],
        'notification_count' => count($notices),
        'notifications' => array_map(
            static fn(array $n): array => [
                'status' => $n['STATUS'],
                'signature_valid' => (bool) $n['SIGNATURE_VALID'],
                'response_code' => $n['RESPONSE_CODE'],
            ], $notices
        ),
        'job_count' => count($jobs),
        'jobs' => $jobReport,
        'payment_count' => count($payments),
        'payments' => $paymentReport,
        'checks' => [
            'review_has_no_automatic_fiscal_job' => $reviewProtected,
            'at_most_one_job_per_intent' => count($jobs) <= 1,
            'at_most_one_charge_per_order' => count($payments) <= 1,
            'charges_fully_allocated' => count($payments) === 0 ? null : $paymentAllocationsBalanced,
            'funds_fully_attributed' => count($payments) === 0 ? null : $allFundsAttributed,
            'jobs_terminal_with_invoice_and_payment' => count($jobs) === 0 ? null : $allJobsTerminal,
        ],
        'database_mutations_sent' => false,
        'external_requests_sent' => false,
        'workers_invoked' => false,
        'redsys_sandbox_verified' => false,
        'production_authorized' => false,
    ]);
} catch (Throwable) {
    uc014AuditRespond(503, ['ok' => false, 'error' => 'ISOLATED_ORDER_AUDIT_FAILED']);
}
