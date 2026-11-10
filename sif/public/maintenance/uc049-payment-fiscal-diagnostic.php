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
$private = $root . '/private';
$privateConfig = $private . '/config';
$rootReal = realpath($root);
$privateReal = realpath($private);
$configReal = realpath($privateConfig);
$webroot = realpath($root . '/public');
// Support canonical hosting paths even when a parent of htdocs is an alias;
// never accept private/config itself as a symlink or inside the webroot.
$privateOk = is_string($rootReal) && is_string($privateReal)
    && is_string($configReal)
    && is_dir($private) && !is_link($private)
    && is_dir($privateConfig) && !is_link($privateConfig)
    && $privateReal === $rootReal . '/private'
    && $configReal === $privateReal . '/config'
    && ($webroot === false || !str_starts_with($configReal . '/', $webroot . '/'));
$authenticated = false;
$authUnavailable = false;
if ($privateOk && !is_link($tokenPath) && is_file($tokenPath)) {
    // ftruncate and unlink UNDER an exclusive file lock: two concurrent
    // requests cannot both authenticate with the same one-use credential.
    $handle = @fopen($tokenPath, 'r+');
    if (is_resource($handle)) {
        try {
            if (@flock($handle, LOCK_EX | LOCK_NB)) {
                try {
                    clearstatcache(true, $tokenPath);
                    $stat = @fstat($handle);
                    $pathStat = @lstat($tokenPath);
                    $regular = is_array($stat) && is_array($pathStat)
                        && (((int) $stat['mode'] & 0170000) === 0100000)
                        && ((int) ($stat['nlink'] ?? 0) === 1)
                        && $stat['ino'] === $pathStat['ino']
                        && $stat['dev'] === $pathStat['dev'];
                    if ($regular) {
                        @rewind($handle);
                        $token = @stream_get_contents($handle, 256);
                        $token = is_string($token) ? trim($token) : '';
                        if (strlen($token) >= 32 && strlen($token) <= 128
                            && preg_match('/^[A-Za-z0-9_-]{32,128}$/D', $token) === 1
                            && hash_equals($token, $provided)) {
                            // Consume before any database or fiscal read.
                            $authenticated = @ftruncate($handle, 0)
                                && @fflush($handle) && @unlink($tokenPath);
                            if (!$authenticated) $authUnavailable = true;
                        }
                    }
                } finally {
                    @flock($handle, LOCK_UN);
                }
            } else {
                $authUnavailable = true;
            }
        } finally {
            @fclose($handle);
        }
    } else {
        $authUnavailable = true;
    }
}
unset($token, $provided, $_POST['token']);
if (!$authenticated) {
    http_response_code($authUnavailable ? 503 : 403);
    echo $authUnavailable
        ? '{"ok":false,"error":"TOKEN_LOCK_OR_CONSUMPTION_UNAVAILABLE"}'
        : '{"ok":false,"error":"UNAUTHORIZED"}';
    exit;
}


$stage = 'BOOTSTRAP';
try {
    require $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development') {
        throw new \RuntimeException('Unexpected environment');
    }
    // Gather deployment evidence even when SIF DB is down. This is the
    // main reason this temporary diagnostic exists; do not return an empty 503
    // before checking the actual PHP files loaded on the server.
    $db = null;
    $issues = [];
    $out = [
        'ok' => true,
        'read_only' => true,
        'environment' => 'development',
        'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        'sif_database_connected' => false,
        'sif_database_target' => 'NOT_VERIFIED',
        'web_database_connected' => false,
        'web_database_target' => 'NOT_VERIFIED',
        'mysql_clock_offset_minutes' => null,
        'runtime' => [
            'redsys_deferred_dispatcher' => is_file($root . '/src/Service/RedsysDeferredCallbackDispatcher.php'),
            'redsys_worker' => is_file($root . '/scripts/process-redsys-callback-queue.php'),
            'aeat_worker' => is_file($root . '/scripts/run-aeat-worker.php'),
            'pdf_worker' => is_file($root . '/scripts/run-document-worker.php'),
            'course_mail_worker' => is_file($root . '/scripts/process-course-notification-outbox.php'),
            'fiscal_mail_planner' => is_file($root . '/scripts/queue-course-fiscal-invoice-mail.php'),
            'aeat_mode' => in_array(($config['aeat']['mode'] ?? null), ['test', 'production'], true)
                ? (string) $config['aeat']['mode'] : 'disabled_or_unknown',
            'fiscal_mail_auto_enqueue' => getenv('SIF_COURSE_FISCAL_INVOICE_AUTO_ENQUEUE') === '1',
            'fiscal_mail_smtp_enabled' => getenv('SIF_COURSE_FISCAL_EMAIL_SMTP_ENABLED') === '1',
            'redsys_cron_mode' => strtoupper((string) (getenv('SIF_REDSYS_CRON_DEV_MODE') ?: 'PREFLIGHT')) === 'RUN' ? 'RUN' : 'PREFLIGHT_OR_UNKNOWN',
            'redsys_cron_enabled' => getenv('SIF_REDSYS_CRON_DEV_ENABLED') === '1',
            'smtp_enabled' => getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1',
        ],
    ];
    // Read-only deployment fingerprint and native PHP parse check. Critical
    // for FTP deployments: main's source may differ from what Comvive runs.
    // PHP_TOKEN_PARSE compiles syntax without including or executing the file.
    $stage = 'SOURCE_CHECK';
    $expected = [
        'REDSYS_WORKER' => ['scripts/process-redsys-callback-queue.php', '52c8311ce8e0d6cfbd4d6172d72a0bcc81c780a0'],
        'REDSYS_DISPATCHER' => ['src/Service/RedsysDeferredCallbackDispatcher.php', '12b80f65f3f49f564da2ffab5edfd018616e0d41'],
        'REDSYS_GROUP_HANDLER' => ['src/Service/RedsysGroupInvoiceService.php', '28a03a3f33d00aaa3f76fd5466da0c57c50ed558'],
        'COURSE_EMAIL_RECIPIENT' => ['src/Service/CoursePaymentBillingRecipient.php', 'b3e8e0a0e03dc1f1c3c29f17f54a1820f836263d'],
        'COURSE_NOTICE_RECOVERY' => ['src/Service/CoursePaymentPostcommitNoticeRecovery.php', 'bbadba77c9c6def6f653ef7766216dfcfc058d9a'],
        'AEAT_WORKER' => ['scripts/run-aeat-worker.php', '41d14f8f6e33252d33e3625b0ba7ddfae94131e3'],
        'DOCUMENT_WORKER' => ['scripts/run-document-worker.php', 'adfe7bc0c9a3c5ee45669ccd6a675ce41ec72b89'],
        'FISCAL_PDF_RENDERER' => ['src/Service/VerifactuFiscalPdfRenderer.php', '734f836b7785e33857ec53e66dcac1c741fd9a91'],
        'AEAT_DELIVERY_GATE' => ['src/Service/AeatInvoiceDeliveryGate.php', 'e3369fc718e10f107ee43cef808837319eb3741d'],
        'FISCAL_CHECKOUT_GUARD' => ['src/Service/CourseFiscalCheckoutContactGuard.php', '9cb23033a454db64b3c302d0dc29a7741c2df66b'],
        'COURSE_INVOICE_MAIL' => ['src/Service/CourseFiscalInvoiceMailComposer.php', '23b6175c358a781c9b4df5e971d4ccec3ed43c46'],
        'COURSE_INVOICE_PLANNER' => ['src/Service/CourseFiscalInvoiceOutboxPlanner.php', '79c55679d3009d8440c246f81181f160fbb84be1'],
        'SMTP_WORKER' => ['scripts/run-payment-notifications.php', '5de607e1467fc0c50fc04fb7a3e3421a0f267206'],
        'SMTP_COMPOSER' => ['src/Service/NotificationMailComposer.php', '6473f64435b13febbe954ad689771cbeef5321f0'],
        'SMTP_OUTBOX_WORKER' => ['src/Service/PrivatePaymentNotificationWorker.php', '5322b82a7af869af4d82f1474a4a3c23c749c4b8'],
    ];
    $out['php_runtime'] = [
        'version' => PHP_VERSION,
        'pdo_mysql' => in_array('mysql', \PDO::getAvailableDrivers(), true),
        'openssl' => extension_loaded('openssl'),
        'curl' => extension_loaded('curl'),
        'dom' => extension_loaded('dom'),
        'soap' => extension_loaded('soap'),
    ];
    $out['source_checks'] = [];
    foreach ($expected as $label => [$relative, $expectedSha]) {
        $file = $root . '/' . $relative;
        if (!is_file($file) || is_link($file) || !is_readable($file)) {
            $out['source_checks'][$label] = 'MISSING_OR_UNREADABLE';
            continue;
        }
        $source = @file_get_contents($file);
        if (!is_string($source)) {
            $out['source_checks'][$label] = 'READ_FAILED';
            continue;
        }
        try {
            token_get_all($source, TOKEN_PARSE);
            $actualSha = sha1('blob ' . strlen($source) . "\0" . $source);
            $out['source_checks'][$label] = hash_equals($expectedSha, $actualSha)
                ? 'EXACT_DEPLOYMENT' : 'DIFFERENT_VERSION';
        } catch (\ParseError) {
            $out['source_checks'][$label] = 'PHP_PARSE_ERROR';
        } catch (\Throwable) {
            $out['source_checks'][$label] = 'PHP_SOURCE_CHECK_FAILED';
        }
    }
    unset($expected, $source, $actualSha);
    $stage = 'SIF_DATABASE';
    $wrongDatabase = false;
    try {
        $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
        // The database server enforces SELECT-only for this entire diagnostic,
        // even if an accidental writer query is introduced in the future.
        $db->exec('SET TRANSACTION READ ONLY');
        if (!$db->beginTransaction()) {
            throw new \RuntimeException('Read-only transaction unavailable');
        }
        // Host/env labels alone are not proof that runtime-secrets.ini targets
        // the DEV schema. Refuse all fiscal reads when credentials point to
        // any other SIF database, especially production's 'factures'.
        $dbName = $db->query('SELECT DATABASE()');
        if (!$dbName || $dbName->fetchColumn() !== 'sif_dev') {
            $wrongDatabase = true;
            throw new \RuntimeException('Unexpected fiscal database target');
        }
        $out['sif_database_target'] = 'SIF_DEV_VERIFIED';
        $clock = $db->query(
            'SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW()) AS OFFSET_MINUTES'
        );
        if (!$clock) throw new \RuntimeException('Database clock unavailable');
        $out['mysql_clock_offset_minutes'] = (int) $clock->fetchColumn();
        $out['sif_database_connected'] = true;
    } catch (\Throwable) {
        $issues[] = $wrongDatabase
            ? 'SIF_DATABASE_TARGET_MISMATCH' : 'SIF_DATABASE_UNAVAILABLE';
        if ($wrongDatabase) $out['sif_database_target'] = 'MISMATCH';
        if ($db instanceof \PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        $db = null;
    }
    $stage = 'WEB_DATABASE';
    try {
        $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        $webDbName = $web->query('SELECT DATABASE()');
        $out['web_database_connected'] = $webDbName
            && $webDbName->fetchColumn() === 'web_dev';
        $out['web_database_target'] = $out['web_database_connected']
            ? 'WEB_DEV_VERIFIED' : 'MISMATCH';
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

    // Private Comvive cron evidence. Never echo raw JSON: recovery logs can
    // contain DS_ORDER, invoice number or user-selected reasons.
    $stage = 'MORE_WORKER_HEARTBEATS';
    foreach ([
        'course_notice_recovery_last' => 'course-notice-recovery-last.json',
        'course_fiscal_mail_last' => 'course-fiscal-mail-last.json',
    ] as $kind => $filename) {
        $path = $root . '/private/logs/' . $filename;
        $out[$kind] = null;
        if (!is_file($path) || is_link($path) || !is_readable($path)) continue;
        $raw = @file_get_contents($path);
        $report = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($report)) continue;
        $safe = [];
        foreach (['status','mode','error_code'] as $field) {
            $value = $report[$field] ?? null;
            if (is_string($value) && preg_match('/^[A-Z0-9_]{1,70}$/D', $value) === 1) {
                $safe[$field] = $value;
            }
        }
        if (is_string($report['checked_at_utc'] ?? null)
            && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D',
                $report['checked_at_utc']) === 1) {
            $safe['checked_at_utc'] = $report['checked_at_utc'];
        }
        $out[$kind] = $safe;
    }

    $stage = 'QUEUES';
    if ($db instanceof \PDO) {
    // Diagnose schema drift before a specific SELECT fails. No table or
    // column names come from the browser: all identifiers are fixed code.
    $stage = 'SCHEMA';
    $requiredColumns = [
        'redsys_payment_intent' => ['UUID_INTENT','DS_ORDER','STATUS','SOURCE_TYPE','SNAPSHOT_JSON'],
        'redsys_notifications' => ['ID','DS_ORDER','STATUS','SIGNATURE_VALID','RESPONSE_CODE'],
        'redsys_callback_queue' => ['UUID_INTENT','STATUS','ATTEMPTS','UUID_FACTURA','UUID_PAYMENT','AVAILABLE_AT'],
        'payment_transaction' => ['UUID_PAYMENT','DS_ORDER','TIPUS_MOVIMENT','ESTAT'],
        'payment_allocation' => ['UUID_PAYMENT','UUID_FACTURA'],
        'factura' => ['UUID_FACTURA','ESTAT_FACTURA','ESTAT_AEAT'],
        'factura_registres' => ['UUID_FACTURA','FISCAL_ORDER','ESTAT_AEAT','DATE_SENT'],
        'fiscal_queue' => ['UUID_FACTURA','STATUS','SENT_AT','PAYLOAD_JSON'],
        'document_job' => ['UUID_FACTURA','DOCUMENT_TYPE','STATUS','FINISHED_AT'],
        'factura_documents' => ['UUID_FACTURA','TIPUS','ESTAT'],
        'notification_outbox' => ['ID','UUID_NOTIFICATION','UUID_FACTURA','TEMPLATE_CODE','STATUS','SENT_AT'],
        'course_payment_fiscal_link' => ['DS_ORDER','UUID_FACTURA','UUID_PAYMENT'],
    ];
    try {
        $schema = $db->query(
            "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('redsys_payment_intent','redsys_notifications',
               'redsys_callback_queue','payment_transaction','payment_allocation',
               'factura','factura_registres','fiscal_queue','document_job',
               'factura_documents','notification_outbox','course_payment_fiscal_link')"
        );
        if (!$schema) throw new \RuntimeException('Read-only schema inventory unavailable');
        $present = [];
        foreach ($schema->fetchAll(\PDO::FETCH_ASSOC) as $column) {
            $tableName = (string) ($column['TABLE_NAME'] ?? '');
            $columnName = (string) ($column['COLUMN_NAME'] ?? '');
            if (isset($requiredColumns[$tableName])) {
                $present[$tableName][$columnName] = true;
            }
        }
        foreach ($requiredColumns as $tableName => $names) {
            $missing = array_values(array_filter($names,
                static fn (string $name): bool => !isset($present[$tableName][$name])));
            $out['schema_checks'][$tableName] = $missing === [] ? 'OK' : [
                'status' => 'MISSING_COLUMNS_OR_TABLE',
                'columns' => $missing,
            ];
        }
    } catch (\Throwable) {
        $issues[] = 'SCHEMA_INVENTORY_UNAVAILABLE';
        $out['schema_checks'] = null;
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
        try {
            $out['queue_counts'][$table] = $statusCounts($db, $table);
        } catch (\Throwable) {
            $out['queue_counts'][$table] = null;
            $issues[] = strtoupper($table) . '_UNAVAILABLE';
        }
    }

    // Last completed work is evidence of progress, not proof that a cron is
    // currently scheduled. Times below are MySQL-local, never relabeled UTC.
    $stage = 'PIPELINE_ACTIVITY';
    $lastActivityQueries = [
        'aeat_last_sent_mysql' =>
            "SELECT MAX(SENT_AT) FROM fiscal_queue WHERE STATUS = 'SENT'",
        'pdf_last_finished_mysql' =>
            "SELECT MAX(FINISHED_AT) FROM document_job
             WHERE DOCUMENT_TYPE = 'PDF' AND STATUS = 'COMPLETED'",
        'course_receipt_last_sent_mysql' =>
            "SELECT MAX(SENT_AT) FROM notification_outbox
             WHERE TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED' AND STATUS = 'SENT'",
        'fiscal_invoice_mail_last_sent_mysql' =>
            "SELECT MAX(SENT_AT) FROM notification_outbox
             WHERE TEMPLATE_CODE IN ('COURSE_FISCAL_INVOICE_READY','UC049_FISCAL_INVOICE')
               AND STATUS = 'SENT'",
    ];
    foreach ($lastActivityQueries as $key => $sql) {
        try {
            $stampQuery = $db->query($sql);
            if (!$stampQuery) {
                throw new \RuntimeException('Read-only pipeline activity unavailable');
            }
            $stamp = $stampQuery->fetchColumn();
            $out['pipeline_activity'][$key] =
                is_string($stamp) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(?:\.\d{1,6})?$/D', $stamp)
                    ? $stamp : null;
        } catch (\Throwable) {
            $out['pipeline_activity'][$key] = null;
            $issues[] = strtoupper($key) . '_UNAVAILABLE';
        }
    }

    if ($dsOrder !== '') {
        $stage = 'ORDER_LOOKUP';
        try {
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
            'SELECT STATUS FROM fiscal_queue
             WHERE UUID_FACTURA = ? ORDER BY ID DESC LIMIT 1',
            [$invoiceUuid]
        );
        $aeatRecord = $invoiceUuid === '' ? null : $one($db,
            'SELECT TIPUS_REGISTRE, ESTAT_AEAT, DATE_SENT
             FROM factura_registres WHERE UUID_FACTURA = ?
             ORDER BY FISCAL_ORDER DESC LIMIT 1',
            [$invoiceUuid]
        );
        $pdfJob = $invoiceUuid === '' ? null : $one($db,
            "SELECT STATUS, ATTEMPTS FROM document_job
             WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = 'PDF'
             ORDER BY ID DESC LIMIT 1",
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
        $economicCommitted = $pay !== null && ($pay['ESTAT'] ?? null) === 'CONFIRMED'
            && ($pay['TIPUS_MOVIMENT'] ?? null) === 'CHARGE'
            && $invoice !== null && ($invoice['ESTAT_FACTURA'] ?? null) === 'ISSUED';
        $isPostcommitIncident = $economicCommitted
            && $q !== null && ($q['STATUS'] ?? null) === 'INCIDENT';
        $out['order'] = [
            'economic_committed' => $economicCommitted,
            'postcommit_incident' => $isPostcommitIncident,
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
            'aeat_record' => $aeatRecord === null ? 'MISSING' : (string) $aeatRecord['ESTAT_AEAT'],
            'aeat_record_sent' => is_string($aeatRecord['DATE_SENT'] ?? null)
                && $aeatRecord['DATE_SENT'] !== '',
            'pdf_job' => $pdfJob === null ? 'MISSING' : (string) $pdfJob['STATUS'],
            'pdf_job_attempts' => $pdfJob === null ? null : (int) $pdfJob['ATTEMPTS'],
            'pdf_document' => $pdf === null ? 'MISSING' : (string) $pdf['ESTAT'],
            'qr_aeat_cotejo' => 'NOT_CHECKED',
            'mail' => $mail,
        ];
        // An INCIDENT can occur AFTER invoice and CHARGE commit. Such a job
        // must NOT be replayed just to recover an SMTP/outbox failure.
        $attention = [];
        if ($isPostcommitIncident) $attention[] = 'POSTCOMMIT_INCIDENT_NO_ECONOMIC_REPLAY';
        if ($pay !== null && $paymentAllocationCount > 1) $attention[] = 'MULTI_INVOICE_REQUIRES_SCOPED_REVIEW';
        if ($economicCommitted && $invoice['ESTAT_AEAT'] !== 'ACCEPTED') {
            $attention[] = 'AEAT_STATUS_REQUIRES_FOLLOWUP';
        }
        if ($economicCommitted && $mail === []) $attention[] = 'COURSE_NOTICE_RECOVERY_MAY_BE_NEEDED';
        $out['order']['attention'] = $attention;
        $out['order']['next_check'] = match (true) {
            $i === null => 'CHECK_PAY_INTENT',
            $n === null => 'CHECK_BANK_CALLBACK',
            (int) $n['SIGNATURE_VALID'] !== 1 => 'CHECK_BANK_SIGNATURE',
            $economicCommitted && (
                $fiscal === null || $fiscal['STATUS'] !== 'SENT'
                || $invoice['ESTAT_AEAT'] !== 'ACCEPTED'
                || $aeatRecord === null || $aeatRecord['ESTAT_AEAT'] !== 'ACCEPTED'
                || empty($aeatRecord['DATE_SENT'])
            ) => 'CHECK_AEAT_WORKER_WITHOUT_REISSUING_INVOICE',
            $economicCommitted && ($pdf === null || $pdf['ESTAT'] !== 'READY')
                => 'CHECK_PDF_WORKER_WITHOUT_REISSUING_INVOICE',
            $economicCommitted => 'CHECK_COURSE_INVOICE_MAIL_AND_POSTCOMMIT_NOTICES',
            $q === null => 'CHECK_CALLBACK_QUEUE',
            $q['STATUS'] === 'INCIDENT' => 'RECONCILE_REDSYS_INCIDENT',
            (int) $q['ATTEMPTS'] === 0 && (bool) $q['IS_DUE'] => 'REDSYS_WORKER_NOT_CLAIMING',
            $q['STATUS'] !== 'PROCESSED' => 'CHECK_REDSYS_WORKER',
            default => 'RECONCILE_SIF_MONEY_FISCAL_GRAPH',
        };
        } catch (\Throwable) {
            $issues[] = 'ORDER_READ_UNAVAILABLE';
            $out['order'] = ['status' => 'UNAVAILABLE', 'next_check' => 'CHECK_DIAGNOSTIC_SCHEMA'];
        }
    }
    if ($db->inTransaction()) $db->rollBack();
    } else {
        $out['queue_counts'] = null;
        $out['pipeline_activity'] = null;
        if ($dsOrder !== '') $out['order'] = [
            'status' => 'UNAVAILABLE', 'next_check' => 'CHECK_SIF_CONNECTION',
        ];
    }
    $out['diagnostic_status'] = $issues === [] ? 'COMPLETE' : 'PARTIAL';
    $out['issues'] = array_values(array_unique($issues));
    $out['ok'] = $issues === [];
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
