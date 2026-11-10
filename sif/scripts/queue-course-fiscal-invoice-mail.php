<?php

declare(strict_types=1);

/**
 * PAY private CLI. Comvive may select this file with no arguments:
 * default PREFLIGHT is read-only. ENQUEUE requires a private DEV opt-in.
 *
 * This queues verified invoice email work; it NEVER calls SMTP, issues a new
 * invoice, replays Redsys, submits to AEAT, or changes a fiscal document.
 */
if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) http_response_code(404);
    exit(1);
}
if (count($argv) > 2
    || (count($argv) === 2 && $argv[1] !== '--dry-run')) {
    fwrite(STDERR, "Invalid course fiscal invoice planner arguments\n");
    exit(1);
}

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CourseFiscalInvoiceOutboxPlanner;
use Prisma\Sif\Service\CourseFiscalInvoiceRunRecorder;

$stage = 'BOOTSTRAP';
try {
    $root = dirname(__DIR__);
    require $root . '/src/autoload.php';
    require $root . '/config/load-runtime-secrets.php';
    $config = require $root . '/config/sif.php';

    $stage = 'CONFIG';
    $env = (string) ($config['env'] ?? '');
    $requested = getenv('SIF_COURSE_FISCAL_INVOICE_AUTO_ENQUEUE') === '1';
    $dryRun = in_array('--dry-run', $argv, true) || !$requested;
    // No rollout to PRE/PROD until a separate authorization and end-to-end
    // acceptance has been recorded in the canonical decision register.
    if (!$dryRun && $env !== 'development') {
        fwrite(STDERR, "Course invoice automatic enqueue is DEV-only\n");
        exit(1);
    }
    $base = [
        'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        'environment' => $env,
        'mode' => $dryRun ? 'PREFLIGHT' : 'ENQUEUE',
    ];
    // Abort BEFORE any outbox write when FTP-visible RUN evidence cannot be
    // stored in the private, symlink-safe path outside DocumentRoot.
    if (!CourseFiscalInvoiceRunRecorder::write($root, $base + [
        'status' => 'STARTED', 'ok' => false,
    ])) {
        throw new RuntimeException('Private fiscal mail RUN heartbeat unavailable');
    }
    $stage = 'DATABASE';
    $db = ConnectionFactory::make($config);
    $stage = 'PLANNER';
    $result = (new CourseFiscalInvoiceOutboxPlanner())->run($db, 20, $dryRun);
    $stage = 'COUNTERS';
    $mailTotals = ['outbox_pending' => 0, 'outbox_sent' => 0, 'outbox_sending' => 0, 'outbox_failed' => 0];
    $mailStatuses = $db->query(
        "SELECT STATUS, COUNT(*) AS CNT FROM notification_outbox
         WHERE TEMPLATE_CODE = 'COURSE_FISCAL_INVOICE_READY' GROUP BY STATUS"
    );
    if (!$mailStatuses) throw new RuntimeException('Fiscal mail counters unavailable');
    foreach ($mailStatuses->fetchAll(PDO::FETCH_ASSOC) as $entry) {
        $key = match ((string) $entry['STATUS']) {
            'PENDING' => 'outbox_pending',
            'SENT' => 'outbox_sent',
            'SENDING' => 'outbox_sending',
            'FAILED', 'FAILED_PRE_SEND' => 'outbox_failed',
            default => null,
        };
        if ($key !== null) $mailTotals[$key] += (int) $entry['CNT'];
    }
    $queue = $db->query("SELECT STATUS, COUNT(*) AS CNT FROM fiscal_queue WHERE STATUS IN ('PENDING','RETRY','REVIEW') GROUP BY STATUS");
    if (!$queue) throw new RuntimeException('AEAT queue counters unavailable');
    $aeatTotals = ['aeat_queue_pending' => 0, 'aeat_queue_review' => 0];
    foreach ($queue->fetchAll(PDO::FETCH_ASSOC) as $entry) {
        $key = $entry['STATUS'] === 'REVIEW' ? 'aeat_queue_review' : 'aeat_queue_pending';
        $aeatTotals[$key] += (int) $entry['CNT'];
    }
    $docs = $db->query("SELECT COUNT(*) FROM document_job WHERE DOCUMENT_TYPE = 'PDF' AND STATUS IN ('PENDING','RETRY')");
    if (!$docs) throw new RuntimeException('PDF queue counters unavailable');
    $report = $base + [
        'status' => 'SUCCEEDED', 'ok' => true,
        'scanned' => $result['scanned'], 'eligible' => $result['eligible'],
        'queued' => $result['queued'], 'recipient_review' => $result['recipient_review'],
        'aeat_review' => $result['aeat_review'], 'pdf_review' => $result['pdf_review'],
    ] + $mailTotals + $aeatTotals + ['document_job_pending' => (int) $docs->fetchColumn()];
    if (!CourseFiscalInvoiceRunRecorder::write($root, $report)) {
        throw new RuntimeException('Fiscal mail result heartbeat unavailable');
    }
    $result['environment'] = $env;
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (\Throwable $error) {
    // Never log PDO errors, SMTP config, fiscal snapshots, addresses or emails.
    if (isset($root) && isset($env) && isset($dryRun)) {
        CourseFiscalInvoiceRunRecorder::write($root, [
            'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'environment' => (string) $env,
            'mode' => $dryRun ? 'PREFLIGHT' : 'ENQUEUE',
            'status' => 'FAILED', 'ok' => false, 'error_code' => 'FISCAL_MAIL_' . $stage . '_FAILED',
        ]);
    }
    fwrite(STDERR, "Course invoice delivery planner failed: " . $error::class . "\n");
    exit(1);
}
