<?php

declare(strict_types=1);

/**
 * Temporary PAY-DEV HTTP diagnostic for FTP-only hosting. READ ONLY:
 * no cron/worker execution, queue claims, payment, invoice, AEAT or SMTP.
 * Access: HTTPS POST with a private one-use token (never GET/query/cookie).
 * Remove the endpoint from hosting after diagnosis.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; style-src 'unsafe-inline'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if ($host !== 'pay-dev.prisma.cat'
    || !in_array((string) ($_SERVER['REQUEST_METHOD'] ?? ''), ['GET', 'POST'], true)) {
    http_response_code(404);
    exit('Not found');
}
$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
if (!$https) {
    http_response_code(404);
    exit('Not found');
}

$root = dirname(__DIR__, 2);
try {
    // This loader accepts only SIF_* and approved project namespaces.
    require $root . '/config/load-runtime-secrets.php';
} catch (\Throwable) {
    http_response_code(503);
    exit('Diagnostic configuration unavailable');
}
if (getenv('SIF_ENV') !== 'development') {
    http_response_code(404);
    exit('Not found');
}

$method = (string) $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    // A GET never reads economic data or confirms whether the private token
    // exists. No account/session/GET parameter is an authorization grant.
    echo '<!doctype html><html lang="ca"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>PrisMa · Diagnòstic fiscal PAY-DEV</title>'
        . '<style>body{font:16px system-ui;max-width:720px;margin:3rem auto;padding:1rem;line-height:1.55}'
        . 'label{display:block;margin:1rem 0}input{display:block;padding:.7rem;max-width:100%;width:32rem}'
        . 'button{padding:.8rem 1.2rem;background:#0756a5;color:white;border:0;border-radius:6px}'
        . 'code{background:#eee;padding:.2rem}</style></head><body>'
        . '<h1>Diagnòstic PAY-DEV · SIF / Redsys / AEAT</h1>'
        . '<p>Consulta privada de només lectura. No inicia ni reintenta cap cobrament, '
        . 'factura, enviament a Hisenda o correu.</p>'
        . '<form method="post" autocomplete="off">'
        . '<label>Token temporal privat'
        . '<input type="password" name="token" required minlength="32" maxlength="128" autocomplete="off"></label>'
        . '<label>DS_ORDER (opcional; només lletres i dígits)'
        . '<input type="text" name="ds_order" minlength="4" maxlength="40" pattern="[A-Za-z0-9]{4,40}"></label>'
        . '<button type="submit">Consultar diagnòstic</button>'
        . '</form><p>El token ha de ser al fitxer privat '
        . '<code>private/config/runtime-payment-diagnostic.token</code>, fora del webroot. '
        . 'Es consumeix en cada consulta; cal crear-ne un de nou per repetir-la. '
        . 'Elimina aquest PHP públic per FTP quan acabis.</p></body></html>';
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
$provided = $_POST['token'] ?? null;
$dsOrder = $_POST['ds_order'] ?? '';
if (!is_string($provided) || strlen($provided) < 32 || strlen($provided) > 128
    || !is_string($dsOrder)
    || ($dsOrder !== '' && preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1)) {
    http_response_code(422);
    echo '{"ok":false,"error":"INVALID_INPUT"}';
    exit;
}
$tokenPath = $root . '/private/config/runtime-payment-diagnostic.token';
$token = (!is_link($tokenPath) && is_file($tokenPath) && is_readable($tokenPath))
    ? trim((string) @file_get_contents($tokenPath)) : '';
if (strlen($token) < 32 || strlen($token) > 128
    || preg_match('/^[A-Za-z0-9_-]{32,128}$/D', $token) !== 1
    || !hash_equals($token, $provided)) {
    http_response_code(403);
    echo '{"ok":false,"error":"UNAUTHORIZED"}';
    exit;
}
// Never grant a reusable authenticated URL/session. Consume the single-use
// private token before opening either database or loading business services.
if (!@unlink($tokenPath)) {
    http_response_code(503);
    echo '{"ok":false,"error":"TOKEN_NOT_CONSUMED"}';
    exit;
}
unset($token, $provided, $_POST['token']);

$stage = 'BOOTSTRAP';
try {
    require $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development') {
        throw new \RuntimeException('Unexpected environment');
    }
    $stage = 'SIF_DATABASE';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    // All queries below are fixed, parameterized SELECTs. This endpoint
    // must never include any worker script or acquire a queue lock.
    $clock = $db->query(
        'SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW()) AS OFFSET_MINUTES'
    );
    if (!$clock) throw new \RuntimeException('Database clock unavailable');

    $out = [
        'ok' => true,
        'read_only' => true,
        'environment' => 'development',
        'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        'sif_database_connected' => true,
        'web_database_connected' => false,
        'mysql_clock_offset_minutes' => (int) $clock->fetchColumn(),
        'runtime' => [
            'redsys_deferred_dispatcher' => is_file($root . '/src/Service/RedsysDeferredCallbackDispatcher.php'),
            'redsys_worker' => is_file($root . '/scripts/process-redsys-callback-queue.php'),
            'aeat_worker' => is_file($root . '/scripts/run-aeat-worker.php'),
            'pdf_worker' => is_file($root . '/scripts/run-document-worker.php'),
            'course_mail_worker' => is_file($root . '/scripts/process-course-notification-outbox.php'),
            'fiscal_mail_planner' => is_file($root . '/scripts/queue-course-fiscal-invoice-mail.php'),
            'aeat_mode' => in_array(getenv('SIF_AEAT_MODE'), ['test', 'production'], true)
                ? (string) getenv('SIF_AEAT_MODE') : 'disabled_or_unknown',
            'fiscal_mail_auto_enqueue' => getenv('SIF_COURSE_FISCAL_INVOICE_AUTO_ENQUEUE') === '1',
            'redsys_cron_mode' => strtoupper((string) (getenv('SIF_REDSYS_CRON_DEV_MODE') ?: 'PREFLIGHT')) === 'RUN' ? 'RUN' : 'PREFLIGHT_OR_UNKNOWN',
            'redsys_cron_enabled' => getenv('SIF_REDSYS_CRON_DEV_ENABLED') === '1',
            'smtp_enabled' => getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1',
        ],
    ];
    $stage = 'WEB_DATABASE';
    try {
        $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        $web->query('SELECT 1');
        $out['web_database_connected'] = true;
    } catch (\Throwable) {
        $out['web_database_connected'] = false;
    }

    $stage = 'WORKER_HEARTBEAT';
    $heartbeatPath = $root . '/private/logs/redsys-worker-last.json';
    if (is_file($heartbeatPath) && !is_link($heartbeatPath) && is_readable($heartbeatPath)) {
        $heartbeat = json_decode((string) @file_get_contents($heartbeatPath), true);
        if (is_array($heartbeat)) {
            $hb = [];
            foreach (['status', 'stage', 'setup_error_kind'] as $key) {
                $value = $heartbeat[$key] ?? null;
                if (is_string($value) && preg_match('/^[A-Z0-9_]{1,64}$/D', $value) === 1) {
                    $hb[$key] = $value;
                }
            }
            if (is_string($heartbeat['finished_at_utc'] ?? null)
                && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D',
                    $heartbeat['finished_at_utc']) === 1) {
                $hb['finished_at_utc'] = $heartbeat['finished_at_utc'];
            }
            $out['redsys_last_run'] = $hb;
        }
    }

    $stage = 'QUEUES';
    $statusCounts = static function (\PDO $conn, string $table): array {
        $sql = match ($table) {
            'redsys_callback_queue' => 'SELECT STATUS, COUNT(*) AS CNT FROM redsys_callback_queue GROUP BY STATUS',
            'fiscal_queue' => 'SELECT STATUS, COUNT(*) AS CNT FROM fiscal_queue GROUP BY STATUS',
            'document_job' => "SELECT STATUS, COUNT(*) AS CNT FROM document_job WHERE DOCUMENT_TYPE = 'PDF' GROUP BY STATUS",
            'notification_outbox' => "SELECT STATUS, COUNT(*) AS CNT FROM notification_outbox
                                     WHERE TEMPLATE_CODE IN ('COURSE_PAYMENT_CONFIRMED', 'COURSE_FISCAL_INVOICE_READY',
                                         'UC049_FISCAL_INVOICE') GROUP BY STATUS",
            default => throw new \InvalidArgumentException('Unexpected diagnostic query'),
        };
        $stmt = $conn->query($sql);
        if (!$stmt) throw new \RuntimeException('Queue counter unavailable');
        $counts = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $status = strtoupper((string) ($row['STATUS'] ?? ''));
            if (preg_match('/^[A-Z_]{1,32}$/D', $status) === 1) {
                $counts[$status] = (int) $row['CNT'];
            }
        }
        return $counts;
    };
    foreach (['redsys_callback_queue', 'fiscal_queue', 'document_job', 'notification_outbox'] as $table) {
        $out['queue_counts'][$table] = $statusCounts($db, $table);
    }

    if ($dsOrder !== '') {
        $stage = 'ORDER_LOOKUP';
        $one = static function (\PDO $conn, string $sql, array $params): ?array {
            $stmt = $conn->prepare($sql);
            if (!$stmt || $stmt->execute($params) !== true) {
                throw new \RuntimeException('Read-only diagnostic lookup unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) > 1) {
                throw new \RuntimeException('Ambiguous diagnostic record');
            }
            return $rows[0] ?? null;
        };
        $i = $one($db,
            'SELECT UUID_INTENT, STATUS, SOURCE_TYPE
             FROM redsys_payment_intent
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 2',
            [$dsOrder, $dsOrder]
        );
        $n = $one($db,
            'SELECT ID, STATUS, SIGNATURE_VALID, RESPONSE_CODE
             FROM redsys_notifications
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 2',
            [$dsOrder, $dsOrder]
        );
        $q = $i === null ? null : $one($db,
            'SELECT STATUS, ATTEMPTS, UUID_FACTURA, UUID_PAYMENT,
                    (AVAILABLE_AT <= NOW()) AS IS_DUE
             FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 2',
            [$i['UUID_INTENT']]
        );
        $pay = $one($db,
            "SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT
             FROM payment_transaction
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
               AND TIPUS_MOVIMENT = 'CHARGE' LIMIT 2",
            [$dsOrder, $dsOrder]
        );
        $invoiceUuid = is_string($q['UUID_FACTURA'] ?? null) ? $q['UUID_FACTURA'] : '';
        $paymentAllocationCount = 0;
        if ($pay !== null) {
            // Money/invoice may have COMMITTED even if a later legacy
            // projection failed before queue PROCESSED persisted its UUID.
            $alloc = $db->prepare(
                'SELECT DISTINCT UUID_FACTURA FROM payment_allocation
                 WHERE UUID_PAYMENT = ? LIMIT 2'
            );
            if (!$alloc || !$alloc->execute([(string) $pay['UUID_PAYMENT']])) {
                throw new \RuntimeException('Read-only payment linkage unavailable');
            }
            $allocations = $alloc->fetchAll(\PDO::FETCH_COLUMN);
            if (!is_array($allocations)) throw new \RuntimeException('Payment linkage fetch failed');
            $paymentAllocationCount = count($allocations);
            if ($invoiceUuid === '' && $paymentAllocationCount === 1) {
                $invoiceUuid = (string) $allocations[0];
            }
        }
        $invoice = $invoiceUuid === '' ? null : $one($db,
            'SELECT ESTAT_FACTURA, ESTAT_AEAT FROM factura WHERE UUID_FACTURA = ? LIMIT 2',
            [$invoiceUuid]
        );
        $fiscal = $invoiceUuid === '' ? null : $one($db,
            'SELECT STATUS, AEAT_ERROR_CODE FROM fiscal_queue
             WHERE UUID_FACTURA = ? ORDER BY ID DESC LIMIT 1',
            [$invoiceUuid]
        );
        $pdf = $invoiceUuid === '' ? null : $one($db,
            "SELECT ESTAT FROM factura_documents
             WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' ORDER BY ID DESC LIMIT 1",
            [$invoiceUuid]
        );
        $mail = [];
        if ($invoiceUuid !== '') {
            $stmt = $db->prepare(
                "SELECT TEMPLATE_CODE, STATUS FROM notification_outbox
                 WHERE UUID_FACTURA = ?
                   AND TEMPLATE_CODE IN ('COURSE_PAYMENT_CONFIRMED', 'COURSE_FISCAL_INVOICE_READY',
                      'UC049_FISCAL_INVOICE')
                 ORDER BY ID DESC LIMIT 10"
            );
            if (!$stmt || !$stmt->execute([$invoiceUuid])) throw new \RuntimeException('Mail lookup unavailable');
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $mail[] = [
                    'type' => (string) $row['TEMPLATE_CODE'],
                    'status' => (string) $row['STATUS'],
                ];
            }
        }
        $out['order'] = [
            'intent' => $i === null ? 'MISSING' : (string) $i['STATUS'],
            'source_type' => $i === null ? null : (string) $i['SOURCE_TYPE'],
            'bank_callback' => $n === null ? 'MISSING' : (string) $n['STATUS'],
            'signed_callback' => $n !== null && (int) $n['SIGNATURE_VALID'] === 1,
            'bank_response_success' => $n !== null
                && ctype_digit((string) $n['RESPONSE_CODE'])
                && (int) $n['RESPONSE_CODE'] < 100,
            'worker_job' => $q === null ? 'MISSING' : (string) $q['STATUS'],
            'worker_attempts' => $q === null ? null : (int) $q['ATTEMPTS'],
            'job_due_mysql' => $q === null ? null : (bool) $q['IS_DUE'],
            'sif_charge' => $pay === null ? 'MISSING' : (string) $pay['ESTAT'],
            'sif_charge_type' => $pay === null ? null : (string) $pay['TIPUS_MOVIMENT'],
            'payment_invoice_allocations' => $paymentAllocationCount,
            'invoice' => $invoice === null ? 'MISSING' : (string) $invoice['ESTAT_FACTURA'],
            'invoice_aeat' => $invoice === null ? null : (string) $invoice['ESTAT_AEAT'],
            'aeat_queue' => $fiscal === null ? 'MISSING' : (string) $fiscal['STATUS'],
            'pdf_document' => $pdf === null ? 'MISSING' : (string) $pdf['ESTAT'],
            'mail' => $mail,
        ];
        $out['order']['next_check'] = match (true) {
            $i === null => 'CHECK_PAY_INTENT',
            $n === null => 'CHECK_BANK_CALLBACK',
            (int) $n['SIGNATURE_VALID'] !== 1 => 'CHECK_BANK_SIGNATURE',
            $q === null => 'CHECK_CALLBACK_QUEUE',
            (string) $q['STATUS'] === 'INCIDENT' => 'RECONCILE_REDSYS_INCIDENT',
            (int) $q['ATTEMPTS'] === 0 && (bool) $q['IS_DUE'] => 'REDSYS_WORKER_NOT_CLAIMING',
            (string) $q['STATUS'] !== 'PROCESSED' => 'CHECK_REDSYS_WORKER',
            $pay === null || $invoice === null => 'RECONCILE_SIF_MONEY_FISCAL_GRAPH',
            $fiscal === null || (string) $fiscal['STATUS'] !== 'SENT' => 'CHECK_AEAT_WORKER',
            $pdf === null || (string) $pdf['ESTAT'] !== 'READY' => 'CHECK_PDF_WORKER',
            default => 'CHECK_FISCAL_MAIL',
        };
    }
    echo json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
} catch (\Throwable) {
    // Errors are restricted to a fixed stage; SQL/errors/paths and PII never
    // reach the public response. No diagnostic ever retries any operation.
    http_response_code(503);
    echo json_encode([
        'ok' => false, 'read_only' => true,
        'error' => 'DIAGNOSTIC_SOURCE_UNAVAILABLE',
        'stage' => $stage,
    ], JSON_THROW_ON_ERROR) . "\n";
}
