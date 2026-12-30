<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/CronLogFileNamer.php';

/**
 * Private Comvive worker-result journal; whitelist only non-sensitive fields.
 * Recording is required before invoking a transport or document writer.
 */
final class PostPaymentCronResultRecorder
{
    private const ROLES = [
        'AEAT_TEST' => 'postpayment-aeat-test-last.json',
        // Separate DEV-only 20-record SOAP candidate; never overwrite legacy.
        'AEAT_BATCH20_DEV' => 'aeat-batch20-dev-last.json',
        'AEAT_READINESS' => 'postpayment-aeat-readiness-last.json',
        'PDF' => 'postpayment-pdf-last.json',
        'COURSE_SMTP_QA' => 'postpayment-course-mail-last.json',
        'RECEIPT_SMTP_QA' => 'postpayment-receipt-mail-last.json',
        'GIFT_SMTP_QA' => 'postpayment-gift-mail-last.json',
        'MANUAL_INVOICE_SMTP_QA' => 'manual-invoice-mail-last.json',
        'MANUAL_INVOICE_PREFLIGHT' => 'manual-invoice-preflight-last.json',
        'MANUAL_INVOICE_PURE_QA' => 'manual-invoice-pure-qa-last.json',
        'PAYMENT_DENIED_MAIL_QA' => 'postpayment-denied-mail-last.json',
        'COURSE_LEGACY_PLAN' => 'course-legacy-notice-plan-last.json',
        'COURSE_LEGACY_SMTP_QA' => 'course-legacy-notice-mail-last.json',
        'USOC_SECRETARY_SMTP_QA' => 'usoc-secretary-mail-last.json',
        'DISCOUNT_EVIDENCE_SMTP_QA' => 'discount-evidence-mail-last.json',
        'NOVICE_SECRETARY_SMTP_QA' => 'novice-secretary-mail-last.json',
        'AEAT_INCIDENT_MAIL' => 'aeat-incident-mail-last.json',
    ];

    // New readable cron aliases receive separate reports; direct legacy launchers
    // still write to ROLES without renaming or losing operational history.
    private const ALIASES = [
        'AEAT_TEST' => 'factures-enviar-registres-aeat',
        'AEAT_BATCH20_DEV' => 'factures-enviar-registres-aeat-lot20',
        'PDF' => 'factures-generar-pdf',
        'COURSE_SMTP_QA' => 'correus-confirmacio-pagament-curs',
        'RECEIPT_SMTP_QA' => 'correus-resguards-pack-grup',
        'GIFT_SMTP_QA' => 'correus-confirmacio-pagament-regal',
        'MANUAL_INVOICE_SMTP_QA' => 'correus-factures-manuals',
        'MANUAL_INVOICE_PREFLIGHT' => 'factures-manuals-preflight',
        'MANUAL_INVOICE_PURE_QA' => 'factures-manuals-qa-pura',
        'PAYMENT_DENIED_MAIL_QA' => 'correus-pagaments-denegats',
        'COURSE_LEGACY_PLAN' => 'avisos-interns-curs-preparar-cua',
        'COURSE_LEGACY_SMTP_QA' => 'correus-avisos-interns-curs',
        'USOC_SECRETARY_SMTP_QA' => 'correus-validacions-usoc',
        'DISCOUNT_EVIDENCE_SMTP_QA' => 'correus-descomptes-documentals',
        'NOVICE_SECRETARY_SMTP_QA' => 'correus-docent-novell',
        'AEAT_INCIDENT_MAIL' => 'correus-incidencies-aeat',
    ];

    public static function blocked(string $root, string $role, string $code): void
    {
        if (!isset(self::ROLES[$role])) return;
        if (!self::store($root, $role, [
            'started_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'environment' => self::reportEnvironment($role),
            'status' => 'BLOCKED',
            'error_code' => $code,
            'worker_result' => null,
        ])) {
            // The absence of a report is itself an operational failure.
            // Comvive can show this fixed stderr code without any paths,
            // exception messages, runtime values or fiscal data.
            fwrite(STDERR, "POSTPAYMENT_PRIVATE_REPORT_WRITE_FAILED\n");
        }
    }

    public static function arm(string $root, string $role): bool
    {
        if (!isset(self::ROLES[$role])) {
            return false;
        }
        $started = gmdate('Y-m-d\TH:i:s\Z');
        if (!self::store($root, $role, [
            'started_at_utc' => $started,
            'environment' => self::reportEnvironment($role),
            'status' => 'STARTED',
        ])) {
            return false;
        }

        // Capture canonical CLI output even when its script terminates using
        // exit(). Never copy raw JSON, SMTP content or AEAT response to file.
        ob_start();
        register_shutdown_function(static function () use ($root, $role, $started): void {
            $raw = ob_get_contents();
            if (ob_get_level() > 0) ob_end_clean();
            $data = is_string($raw) && strlen($raw) < 65536
                ? json_decode($raw, true) : null;
            $payload = is_array($data) ? $data : [];
            $isAeatReadiness = $role === 'AEAT_READINESS';
            $success = $isAeatReadiness
                ? (($payload['ready_to_send'] ?? null) === true)
                : (($payload['ok'] ?? null) === true);
            if (in_array($role, [
                'AEAT_INCIDENT_MAIL', 'AEAT_BATCH20_DEV', 'PDF',
                'MANUAL_INVOICE_SMTP_QA', 'MANUAL_INVOICE_PREFLIGHT',
                'MANUAL_INVOICE_PURE_QA',
            ], true)) {
                // A fatal after an apparent CLI success must not be recorded
                // as a successful fiscal/SMTP run.
                $lastError = error_get_last();
                if (is_array($lastError) && in_array(($lastError['type'] ?? null),
                    [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                    $success = false;
                }
            }
            $operationalTestReady = $isAeatReadiness
                && ($payload['migration_audit_checked'] ?? true) === false
                && ($payload['checks']['aeat_operational_ready'] ?? false) === true;
            $state = $payload['status'] ?? (
                $isAeatReadiness
                    ? ($success
                        ? ($operationalTestReady
                            ? 'AEAT_OPERATIONAL_READY_NO_SEND' : 'READY_NO_SEND')
                        : 'REVIEW_REQUIRED')
                    : null
            );
            $summary = [
                'started_at_utc' => $started,
                'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
                'environment' => self::reportEnvironment($role),
                'status' => $success ? 'SUCCEEDED' : 'BLOCKED_OR_FAILED',
                'worker_result' => [
                    'ok' => $success,
                    'status' => is_string($state) && preg_match('/^[A-Z0-9_]{1,45}$/D', $state)
                        ? $state : 'UNKNOWN',
                ],
            ];
            if ($role === 'AEAT_INCIDENT_MAIL') {
                // Whitelist operational counts only. Never persist event UUIDs,
                // invoice data, names, recipients or SMTP provider messages.
                $plans = is_array($payload['plan'] ?? null) ? $payload['plan'] : [];
                $resolutions = is_array($payload['resolutions'] ?? null)
                    ? $payload['resolutions'] : [];
                $deliveries = is_array($payload['delivery'] ?? null) ? $payload['delivery'] : [];
                $queued = 0;
                $review = 0;
                foreach (array_merge($plans, $resolutions) as $item) {
                    $status = is_array($item) ? ($item['status'] ?? '') : '';
                    if ($status === 'QUEUED') {
                        $queued += 1; // Only SUPORT receives AEAT incident SMTP
                    } elseif ($status === 'REVIEW_REQUIRED') {
                        $review++;
                    }
                }
                $sent = 0;
                $pending = 0;
                foreach ($deliveries as $item) {
                    $status = is_array($item) ? ($item['status'] ?? '') : '';
                    if ($status === 'SENT') {
                        $sent++;
                    } elseif (in_array($status,
                        ['NOT_DUE_YET', 'PENDING', 'QUEUED', 'SIMULATED_READY'], true)) {
                        $pending++;
                    } else {
                        $review++;
                    }
                }
                $mode = ($payload['mode'] ?? null) === 'DRY_RUN' ? 'DRY_RUN' : 'SMTP';
                $mail = [
                    'planned_events' => count($plans),
                    'resolved_events' => count($resolutions),
                    'notifications_queued' => $queued,
                    'delivery_checked' => count($deliveries),
                    'smtp_sent' => $mode === 'SMTP' ? $sent : 0,
                    'pending' => $pending,
                    'review' => $review,
                ];
                $state = !is_array($data) ? 'NO_MACHINE_RESULT'
                    : (!$success ? 'BLOCKED_OR_FAILED'
                        : ($mode === 'DRY_RUN' ? 'DRY_RUN'
                            : ($sent > 0
                                ? ($sent === count($deliveries) ? 'SUCCEEDED' : 'PARTIAL')
                                : ($queued === 0 && count($deliveries) === 0 ? 'IDLE' : 'NO_SEND'))));
                $summary['status'] = $state;
                $summary['worker_result']['status'] = $state;
                $summary['worker_result']['mode'] = $mode;
                $summary['worker_result']['mail'] = $mail;
            }
            if ($role === 'AEAT_TEST' && !is_array($data)) {
                // The canonical worker can exit with stderr only during
                // preflight/transport setup. This is not an AEAT rejection.
                // The read-only AEAT readiness worker identifies the phase.
                $summary['worker_result']['status'] = 'NO_MACHINE_RESULT';
                $summary['worker_result']['reason'] = 'AEAT_WORKER_EXITED_BEFORE_RESULT';
            }
            // Retain only aggregate integers, not invoices, addresses or
            // provider/AEAT payload details.
            foreach (['selected', 'scanned', 'processed', 'failed', 'not_sent', 'attempts',
                'batch_limit', 'accepted', 'accepted_with_errors', 'rejected', 'reconciled',
                'scanned_confirmed', 'scanned_denied', 'eligible_messages',
                'enqueued', 'reused', 'review', 'archive_copies',
                'pending', 'deferred', 'inflight', 'failed_existing'] as $key) {
                if (isset($payload[$key]) && is_int($payload[$key])
                    && $payload[$key] >= 0) {
                    $summary['worker_result'][$key] = $payload[$key];
                }
            }
            if ($role === 'MANUAL_INVOICE_SMTP_QA') {
                foreach (['wait_document','wait_settlement','wait_preparation',
                    'already_terminal','eligible_due','gated_pending'] as $key) {
                    if (isset($payload[$key]) && is_int($payload[$key]) && $payload[$key]>=0)
                        $summary['worker_result'][$key]=$payload[$key];
                }
                // The worker emits only bounded phase/classification counts,
                // never per-invoice identifiers or exception text.
                // A report from an older/mixed worker can omit link_waits.
                // Keep the gap visible without inventing invoice-level cause.
                $summary['worker_result']['link_diagnostic_schema']=2;
                if(($payload['link_diagnostic_schema']??null)===2)
                    $summary['worker_result']['link_worker_diagnostic_schema']=2;
                $waiting=$summary['worker_result']['wait_settlement']??0;
                if($waiting>0&&$waiting<=20){
                    require_once __DIR__.'/InvoicePaymentLinkDiagnostic.php';
                    $summary['worker_result']['link_waits']=InvoicePaymentLinkDiagnostic::completeCounts($payload['link_waits']??null,$waiting);
                }
            }
            if ($role === 'GIFT_SMTP_QA') {
                // Keep the fiscal phase independent of commercial receipt counts.
                foreach (['fiscal_scanned','fiscal_enqueued','fiscal_waiting','fiscal_buyer_scope',
                    'fiscal_review','fiscal_blocked','fiscal_selected','fiscal_sent',
                    'fiscal_pending','fiscal_inflight','fiscal_failed_existing'] as $key) {
                    if (isset($payload[$key]) && is_int($payload[$key]) && $payload[$key]>=0) {
                        $summary['worker_result'][$key]=$payload[$key];
                    }
                }
            }
            // AEAT/worker source values are untrusted and may include private
            // paths, provider responses or credentials. Whitelist bounded
            // machine-readable reason/stage codes only; never copy stderr.
            foreach (['reason', 'stage', 'error_stage', 'configuration_error', 'database_error'] as $field) {
                $value = $payload[$field] ?? null;
                if (is_string($value)
                    && preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $value) === 1) {
                    $summary['worker_result'][$field] = $value;
                }
            }
            if (isset($payload['processed']) && is_bool($payload['processed'])) {
                $summary['worker_result']['processed_job'] = $payload['processed'];
            }
            if ($isAeatReadiness) {
                $summary['worker_result']['ready_to_send'] = $success;
                $summary['worker_result']['technical_ready'] =
                    ($payload['technical_ready'] ?? false) === true;
                $summary['worker_result']['aeat_send_enabled'] =
                    is_bool($payload['aeat_send_enabled'] ?? null) ? $payload['aeat_send_enabled'] : null;
                if ($summary['worker_result']['technical_ready']
                    && $summary['worker_result']['aeat_send_enabled'] === false
                    && !$success) {
                    $summary['status'] = 'AEAT_SEND_DISABLED';
                    $summary['worker_result']['status'] = 'AEAT_SEND_DISABLED';
                }
                // Explicitly label the limited DEV/TEST path without exposing
                // filenames, data, certificates, private paths or DB values.
                $summary['worker_result']['aeat_operational_ready'] =
                    ($payload['checks']['aeat_operational_ready'] ?? false) === true;
                $summary['worker_result']['migration_audit_checked'] =
                    ($payload['migration_audit_checked'] ?? false) === true;
                $schemaReady = $payload['checks']['schema_ready'] ?? null;
                if (is_bool($schemaReady)) {
                    $summary['worker_result']['schema_ready'] = $schemaReady;
                }
                $audit = $payload['schema_audit'] ?? null;
                if (is_array($audit)) {
                    if (is_int($audit['failed_check_count'] ?? null)
                        && $audit['failed_check_count'] >= 0) {
                        $summary['worker_result']['schema_failed_count'] =
                            $audit['failed_check_count'];
                    }
                    $keys = [];
                    foreach (($audit['failed_check_keys'] ?? []) as $key) {
                        if (count($keys) >= 30) break;
                        if (is_string($key)
                            && preg_match('/^[a-zA-Z0-9_.:\-]{1,200}$/D', $key) === 1) {
                            $keys[] = $key;
                        }
                    }
                    $summary['worker_result']['schema_failed_checks'] = $keys;
                }
                $alerts = [];
                foreach (($payload['alerts'] ?? []) as $alert) {
                    if (count($alerts) >= 20) break;
                    if (is_string($alert)
                        && preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $alert) === 1) {
                        $alerts[] = $alert;
                    }
                }
                $summary['worker_result']['alerts'] = $alerts;
                $requiredFailures = [];
                foreach (($payload['configuration_failed_checks'] ?? []) as $check) {
                    if (count($requiredFailures) >= 30) break;
                    if (is_string($check)
                        && preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $check) === 1) {
                        $requiredFailures[] = $check;
                    }
                }
                $summary['worker_result']['configuration_failed_checks'] =
                    $requiredFailures;
                $queue = $payload['queue'] ?? null;
                if (is_array($queue)) {
                    $headStatus = $queue['head']['status'] ?? null;
                    if (is_string($headStatus)
                        && preg_match('/^[A-Z_]{1,40}$/D', $headStatus) === 1) {
                        $summary['worker_result']['queue_head_status'] = $headStatus;
                    }
                    foreach (['due', 'unresolved_dead_letter',
                        'continued_terminal', 'blocked_terminal'] as $number) {
                        if (is_int($queue[$number] ?? null) && $queue[$number] >= 0) {
                            $summary['worker_result']['queue_' . $number] = $queue[$number];
                        }
                    }
                }
            }
            if ($role === 'COURSE_SMTP_QA' && is_array($payload['results'] ?? null)) {
                // The CURS script's "processed" counts inspected notices, not
                // successful SMTP deliveries. Expose only coarse totals, never
                // recipient, invoice, payload, UUID or SMTP provider messages.
                $mailCounts = [
                    'smtp_sent' => 0,
                    'archive_copy_with_smtp' => 0,
                    'waiting_aeat' => 0,
                    'waiting_pdf' => 0,
                    'pending_other' => 0,
                    'review' => 0,
                ];
                foreach (array_slice($payload['results'], 0, 20) as $item) {
                    if (!is_array($item)) continue;
                    $state = $item['status'] ?? null;
                    $reason = $item['reason'] ?? null;
                    if ($state === 'SENT' && ($item['ok'] ?? null) === true) {
                        $mailCounts['smtp_sent']++;
                        if (($item['archive_copy_with_smtp'] ?? null) === true) {
                            $mailCounts['archive_copy_with_smtp']++;
                        }
                    } elseif ($state === 'PENDING' && $reason === 'WAIT_AEAT') {
                        $mailCounts['waiting_aeat']++;
                    } elseif ($state === 'PENDING' && $reason === 'WAIT_PDF') {
                        $mailCounts['waiting_pdf']++;
                    } elseif ($state === 'PENDING' && $reason === 'REVIEW_AEAT') {
                        $mailCounts['review']++;
                    } elseif ($state === 'PENDING') {
                        $mailCounts['pending_other']++;
                    } else {
                        $mailCounts['review']++;
                    }
                }
                $summary['worker_result']['mail'] = $mailCounts;
            }
            if ($role === 'AEAT_TEST') {
                // Distinguish a successful worker invocation from an accepted
                // AEAT registration. No raw response text or fiscal identities.
                $aeatStatus = $payload['aeat_status'] ?? null;
                if (is_string($aeatStatus) && in_array($aeatStatus, [
                    'ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED',
                ], true)) {
                    $summary['worker_result']['status'] = 'AEAT_' . $aeatStatus;
                    $summary['worker_result']['aeat_status'] = $aeatStatus;
                    $summary['worker_result']['aeat_accepted'] = $aeatStatus !== 'REJECTED';
                    $summary['worker_result']['requires_review'] =
                        ($payload['requires_review'] ?? null) === true
                        || $aeatStatus !== 'ACCEPTED';
                }
                if (is_int($payload['queue_id'] ?? null) && $payload['queue_id'] > 0) {
                    $summary['worker_result']['queue_id'] = $payload['queue_id'];
                }
                $queueStatus = $payload['queue_status'] ?? null;
                if (is_string($queueStatus) && in_array($queueStatus, [
                    'PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'SENT', 'DEAD_LETTER',
                ], true)) {
                    $summary['worker_result']['queue_status'] = $queueStatus;
                }
                $policy = $payload['schema_policy'] ?? null;
                if (is_string($policy) && in_array($policy, [
                    'AEAT_OPERATIONAL_TEST',
                    'AEAT_OPERATIONAL_AND_DEPLOYMENT_AUDIT',
                ], true)) {
                    $summary['worker_result']['schema_policy'] = $policy;
                }
            }
            if (!self::store($root, $role, $summary)) {
                fwrite(STDERR, "POSTPAYMENT_WORKER_REPORT_WRITE_FAILED\n");
            }
            if ($role === 'AEAT_INCIDENT_MAIL') {
                // Existing CLI consumers still receive the canonical JSON.
                if (is_string($raw) && strlen($raw) < 65536) {
                    echo $raw;
                }
            } else {
                echo json_encode(['status' => $summary['status'], 'role' => $role],
                    JSON_UNESCAPED_SLASHES), PHP_EOL;
            }
        });
        return true;
    }

    private static function reportEnvironment(string $role): string
    {
        // Legacy offline callers without a runtime keep the historical DEV label.
        if (getenv('SIF_ENV') === false && !in_array($role, ['AEAT_INCIDENT_MAIL', 'GIFT_SMTP_QA', 'PAYMENT_DENIED_MAIL_QA', 'MANUAL_INVOICE_SMTP_QA'], true)) return 'development';
        $environment = strtolower(trim((string) getenv('SIF_ENV')));
        return in_array($environment, ['development', 'test', 'preproduction', 'production'], true)
            ? $environment : 'unknown';
    }

    /** The report directory has already been checked as private and exact.
     * Read only the same bounded regular file; do not follow a replacement
     * symlink or accept an unbounded payload. Failure loses history only. */
    private static function readPreviousManualReport(string $target): ?array
    {
        if (!is_file($target) || is_link($target)) return null;
        $handle = @fopen($target,'rb');
        if ($handle === false) return null;
        try {
            $stat = fstat($handle);
            clearstatcache(true,$target);
            $disk = @lstat($target);
            if (!is_array($stat) || !is_array($disk) || is_link($target)
                || ($stat['mode'] & 0170000)!==0100000
                || $stat['dev']!==$disk['dev'] || $stat['ino']!==$disk['ino']
                || $stat['size']>65536) return null;
            $bytes = stream_get_contents($handle,65537);
            if (!is_string($bytes) || strlen($bytes)>65536) return null;
            $parsed = json_decode($bytes,true,32);
            return is_array($parsed)?$parsed:null;
        } finally { fclose($handle); }
    }

    private static function store(string $root, string $role, array $report): bool
    {
        $private = $root . '/private';
        $directory = $private . '/logs';
        $name = CronLogFileNamer::forAlias(
            $root, self::ALIASES[$role] ?? '', self::ROLES[$role]
        );
        $target = $directory . '/' . $name;
        if (!is_dir($private) || is_link($private)
            || realpath($private) !== $private) {
            return false;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700)
            && !is_dir($directory)) return false;
        if (is_link($directory) || realpath($directory) !== $directory
            || is_link($target)) return false;
        // The minute immediately after WAIT_SETTLEMENT can legitimately
        // select zero rows (the precise retry deadline has not arrived).
        // Keep its last bounded diagnostic distinct from this run's counts.
        if ($role === 'MANUAL_INVOICE_SMTP_QA') {
            require_once __DIR__.'/InvoicePaymentLinkDiagnostic.php';
            $previous = self::readPreviousManualReport($target);
            $last = InvoicePaymentLinkDiagnostic::lastSettlementWait($report, $previous);
            if ($last !== null) $report['last_settlement_wait'] = $last;
        }
        $tmp = $directory . '/.postpayment-run-' . bin2hex(random_bytes(8));
        try {
            $bytes = json_encode($report, JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            $handle = @fopen($tmp, 'x');
            if ($handle === false) return false;
            try {
                if (!@chmod($tmp, 0600)) return false;
                $written = 0;
                while ($written < strlen($bytes)) {
                    $n = @fwrite($handle, substr($bytes, $written));
                    if ($n === false || $n === 0) return false;
                    $written += $n;
                }
                if (!@fflush($handle)) return false;
            } finally {
                fclose($handle);
            }
            return @rename($tmp, $target);
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }
}
