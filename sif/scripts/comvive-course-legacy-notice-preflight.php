<?php

declare(strict_types=1);

/**
 * PAY-DEV private no-args Comvive preflight for the original CURS TPV mails.
 * ALL OPERATIONS ARE READ-ONLY: no payment, invoice, Redsys, AEAT, PDF, email,
 * queue claim, outbox mutation or SMTP connection.
 * Result: htdocs/private/logs/course-legacy-notice-preflight-last.json.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
$report = [
    'diagnostic_version' => 'COURSE_LEGACY_NOTICE_PREFLIGHT_V1',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'mode' => 'READ_ONLY',
    'ready' => false,
    'status' => 'BLOCKED',
    'stage' => 'CONFIG',
    'code' => [],
    'schema' => [],
    'schema_columns' => [],
    'phpmailer_private_library_present' => false,
    'qa_enqueue_gates_ready' => false,
    'qa_send_gates_ready' => false,
    'web_runtime_mail_mode' => 'NOT_SET',
    'web_runtime_qa_compatible' => false,
    'smtp_profile' => [
        'source' => 'WEB_PARAMS_AUTENTIFICACIO_PAGAMENT',
        'ready' => false,
        'transport_verified' => false,
        'status_code' => 'NOT_INSPECTED',
    ],
    'qa_recipient_valid' => false,
    'rollout_cutoff_configured' => false,
    'enqueuing_enabled' => false,
    'mailing_enabled' => false,
];

$save = static function (array $output) use ($root): bool {
    $private = $root . '/private';
    $dir = $private . '/logs';
    if (!is_dir($private) || is_link($private)
        || realpath($private) !== $private
        || (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir))
        || is_link($dir) || realpath($dir) !== $dir) {
        return false;
    }
    $target = $dir . '/course-legacy-notice-preflight-last.json';
    if (is_link($target)) return false;
    $temp = $dir . '/.course-legacy-preflight-' . bin2hex(random_bytes(8));
    try {
        $data = json_encode(
            $output,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ) . "\n";
        $handle = @fopen($temp, 'x');
        if (!is_resource($handle)) return false;
        try {
            if (!@chmod($temp, 0600)) return false;
            $written = 0;
            while ($written < strlen($data)) {
                $length = @fwrite($handle, substr($data, $written));
                if (!is_int($length) || $length < 1) return false;
                $written += $length;
            }
            if (!@fflush($handle)) return false;
        } finally {
            fclose($handle);
        }
        return @rename($temp, $target);
    } finally {
        if (is_file($temp)) @unlink($temp);
    }
};

try {
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new RuntimeException('DEV_ONLY');
    }

    $report['stage'] = 'CODE';
    $paths = [
        'PROFILE' => 'src/Service/CoursePaymentLegacySmtpProfile.php',
        'POLICY' => 'src/Service/CourseLegacyNoticePolicy.php',
        'PLANNER' => 'src/Service/CourseLegacyNoticeOutboxPlanner.php',
        'COMPOSER' => 'src/Service/CourseLegacyNoticeComposer.php',
        'OUTBOX_WORKER' => 'src/Service/PrivatePaymentNotificationWorker.php',
        'MAIL_COMPOSER' => 'src/Service/NotificationMailComposer.php',
        'SMTP_TRANSPORT' => 'src/Service/NotificationPhpMailerTransport.php',
        'COURSE_WORKER' => 'scripts/process-course-notification-outbox.php',
        'PLAN_CRON' => 'scripts/comvive-course-legacy-notice-plan.php',
        'MAIL_CRON' => 'scripts/comvive-course-legacy-notice-mail.php',
    ];
    foreach ($paths as $label => $relative) {
        $path = $root . '/' . $relative;
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            $report['code'][$label] = 'MISSING';
            continue;
        }
        $source = @file_get_contents($path);
        if (!is_string($source) || $source === '') {
            $report['code'][$label] = 'READ_UNAVAILABLE';
            continue;
        }
        try {
            token_get_all($source, TOKEN_PARSE); // syntax only: never include
            $report['code'][$label] = 'SYNTAX_OK';
        } catch (ParseError) {
            $report['code'][$label] = 'PHP_PARSE_ERROR';
        }
    }

    // SMTP transport requires an entirely private vendored PHPMailer.
    // An otherwise green preflight must not encourage enabling SMTP when
    // the actual mail transport would fail before connecting.
    $mailLibrary = $root . '/vendor/phpmailer/src/';
    $report['phpmailer_private_library_present'] = true;
    foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
        $path = $mailLibrary . $file;
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            $report['phpmailer_private_library_present'] = false;
            break;
        }
    }

    $report['stage'] = 'RUNTIME';
    $qa = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    $report['qa_recipient_valid'] = filter_var($qa, FILTER_VALIDATE_EMAIL) !== false
        && strpbrk($qa, "\r\n") === false;
    require_once $root . '/src/autoload.php';
    $report['rollout_cutoff_configured'] =
        \Prisma\Sif\Service\CourseLegacyNoticePolicy::validCutoff(
            (string) (getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: '')
        );
    $report['enqueuing_enabled'] =
        getenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED') === '1';
    $report['mailing_enabled'] =
        getenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED') === '1';
    $report['global_smtp_enabled'] =
        getenv('SIF_NOTIFICATION_SMTP_ENABLED') === '1';
    // WEB already has its own private runtime SMTP policy (mock/sink/redirect).
    // In PAY this is visible only when present in its own private INI. Never
    // include WEB's host-specific loader in a SIF CLI worker.
    $webMode = strtolower(trim((string) (getenv('WEB_DEV_SMTP_MODE') ?: '')));
    $report['web_runtime_mail_mode'] = $webMode === ''
        ? 'NOT_SET' : (in_array($webMode, ['mock','sink','redirect'], true)
            ? strtoupper($webMode) : 'INVALID');
    $report['web_runtime_qa_compatible'] =
        \Prisma\Sif\Service\CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            $webMode, getenv('WEB_DEV_SMTP_TEST_RECIPIENT'), $qa
        );
    $report['php_version'] = PHP_VERSION;

    $report['stage'] = 'WEB_READ';
    try {
        require_once $root . '/src/autoload.php';
        $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        $report['smtp_profile'] =
            (new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
                ->inspect($web, 'development');
    } catch (Throwable) {
        $report['smtp_profile']['ready'] = false;
        $report['smtp_profile']['status_code'] = 'WEB_CONNECTION_UNAVAILABLE';
    }

    $report['stage'] = 'SIF_READ';
    try {
        $sif = \Prisma\Sif\Database\ConnectionFactory::make($config);
        $name = $sif->query('SELECT DATABASE()');
        if (!$name || $name->fetchColumn() !== 'sif_dev') {
            throw new RuntimeException('NOT_SIF_DEV');
        }
        $required = [
            'redsys_payment_intent', 'redsys_notifications',
            'payment_transaction', 'course_payment_fiscal_link',
            'payment_allocation', 'factura', 'notification_outbox',
            'notification_delivery_attempt',
        ];
        $in = implode(',', array_fill(0, count($required), '?'));
        $stmt = $sif->prepare(
            'SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $in . ')'
        );
        if (!$stmt || !$stmt->execute($required)) {
            throw new RuntimeException('TABLE_INVENTORY_FAILED');
        }
        $seen = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!is_array($seen)) throw new RuntimeException('TABLE_FETCH_FAILED');
        foreach ($required as $table) {
            $report['schema'][$table] = in_array($table, $seen, true)
                ? 'PRESENT' : 'MISSING';
        }
        // A table may exist with stale or incomplete columns. Checking only
        // TABLES would turn a broken rollout into a misleading green preflight.
        // Only field names are reported; no rows, recipient data or credentials.
        $requiredColumns = [
            'redsys_payment_intent' => [
                'DS_ORDER','IDPAG','SOURCE_TYPE','SOURCE_ID',
                'SNAPSHOT_JSON','EXPECTED_AMOUNT','CREATED_AT',
            ],
            'redsys_notifications' => [
                'ID','DS_ORDER','STATUS','SIGNATURE_VALID','RESPONSE_CODE','IMPORT',
            ],
            'payment_transaction' => [
                'UUID_PAYMENT','DS_ORDER','IDPAG','ESTAT','TIPUS_MOVIMENT','IMPORT',
            ],
            'course_payment_fiscal_link' => [
                'DS_ORDER','UUID_FACTURA','UUID_PAYMENT',
            ],
            'payment_allocation' => [
                'UUID_PAYMENT','UUID_FACTURA',
            ],
            'factura' => [
                'UUID_FACTURA','NUM_VISIBLE','ESTAT_FACTURA',
            ],
            'notification_outbox' => [
                'ID','UUID_NOTIFICATION','IDEMPOTENCY_KEY','TEMPLATE_CODE',
                'TEMPLATE_VERSION','RECIPIENT_TYPE','RECIPIENT_HASH',
                'PAYLOAD_JSON','UUID_FACTURA','UUID_PAYMENT','STATUS',
                'CORRELATION_ID','CREATED_AT','NEXT_ATTEMPT_AT',
            ],
            'notification_delivery_attempt' => [
                'UUID_DELIVERY_ATTEMPT','UUID_NOTIFICATION','ATTEMPT_NO','STATUS',
            ],
        ];
        $columns = $sif->prepare(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $in . ')'
        );
        if (!$columns instanceof PDOStatement || !$columns->execute($required)) {
            throw new RuntimeException('COLUMN_INVENTORY_FAILED');
        }
        $foundColumns = $columns->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($foundColumns)
            || !in_array($columns->errorCode(), ['00000','02000'], true)) {
            throw new RuntimeException('COLUMN_FETCH_FAILED');
        }
        $byTable = [];
        foreach ($foundColumns as $column) {
            $table = (string) ($column['TABLE_NAME'] ?? '');
            $name = (string) ($column['COLUMN_NAME'] ?? '');
            if (isset($requiredColumns[$table])) {
                $byTable[$table][$name] = true;
            }
        }
        foreach ($requiredColumns as $table => $names) {
            $missing = array_values(array_filter(
                $names, static fn (string $name): bool =>
                    !isset($byTable[$table][$name])
            ));
            $report['schema_columns'][$table] = [
                'status' => $missing === [] ? 'PRESENT' : 'MISSING_COLUMNS',
                'missing' => $missing,
            ];
        }
    } catch (Throwable) {
        $report['schema'] = ['status' => 'SIF_DATABASE_UNAVAILABLE_OR_WRONG_TARGET'];
        $report['schema_columns'] = ['status' => 'SIF_COLUMN_INVENTORY_UNAVAILABLE'];
    }

    $report['stage'] = 'FINISHED';
    $allSources = count($report['code']) === 10
        && count(array_filter($report['code'],
            static fn (string $status): bool => $status === 'SYNTAX_OK')) === 10;
    $allTables = count($report['schema']) === 8
        && count(array_filter($report['schema'],
            static fn (string $status): bool => $status === 'PRESENT')) === 8;
    $allColumns = count($report['schema_columns']) === 8
        && count(array_filter($report['schema_columns'],
            static fn (array $item): bool =>
                ($item['status'] ?? null) === 'PRESENT')) === 8;
    $report['ready'] = $allSources && $allTables && $allColumns
        && $report['phpmailer_private_library_present']
        && $report['smtp_profile']['ready'] === true
        && $report['qa_recipient_valid']
        && $report['rollout_cutoff_configured'];
    // Readiness and permission to send are separate. These booleans
    // describe explicit DEV QA gates, not an SMTP delivery attempt.
    $report['qa_enqueue_gates_ready'] = $report['ready']
        && $report['enqueuing_enabled'];
    // Enqueue may be disabled again after a batch has already been staged.
    // Existing PENDING notifications still have a separately gated QA worker.
    $report['qa_send_gates_ready'] = $report['ready']
        && $report['global_smtp_enabled']
        && $report['mailing_enabled']
        && $report['web_runtime_qa_compatible'];
    // Readiness is not authorization to transmit and does not prove SMTP.
    $report['status'] = $report['ready'] ? 'PREFLIGHT_READY_NO_SEND' : 'REVIEW_REQUIRED';
} catch (Throwable) {
    $report['error_code'] = 'LEGACY_NOTICE_' . match ($report['stage']) {
        'CONFIG' => 'CONFIG_UNAVAILABLE',
        'CODE' => 'CODE_CHECK_FAILED',
        'RUNTIME' => 'RUNTIME_CHECK_FAILED',
        'WEB_READ' => 'WEB_CHECK_FAILED',
        'SIF_READ' => 'SIF_CHECK_FAILED',
        default => 'PREFLIGHT_UNAVAILABLE',
    };
}
$report['finished_at_utc'] = gmdate('Y-m-d\TH:i:s\Z');
if (!$save($report)) {
    fwrite(STDERR, "LEGACY_NOTICE_PREFLIGHT_PRIVATE_LOG_UNAVAILABLE\n");
    exit(1);
}
echo json_encode([
    'ready' => $report['ready'], 'status' => $report['status'],
    'diagnostic_version' => $report['diagnostic_version'],
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($report['ready'] ? 0 : 1);
