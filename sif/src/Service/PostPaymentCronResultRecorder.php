<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Private Comvive worker-result journal; whitelist only non-sensitive fields.
 * Recording is required before invoking a transport or document writer.
 */
final class PostPaymentCronResultRecorder
{
    private const ROLES = [
        'AEAT_TEST' => 'postpayment-aeat-test-last.json',
        'AEAT_INCIDENT_MAIL' => 'aeat-incident-mail-last.json',
        'AEAT_READINESS' => 'postpayment-aeat-readiness-last.json',
        'PDF' => 'postpayment-pdf-last.json',
        'COURSE_SMTP_QA' => 'postpayment-course-mail-last.json',
        'RECEIPT_SMTP_QA' => 'postpayment-receipt-mail-last.json',
        'PAYMENT_DENIED_MAIL_QA' => 'postpayment-denied-mail-last.json',
        'COURSE_LEGACY_PLAN' => 'course-legacy-notice-plan-last.json',
        'COURSE_LEGACY_SMTP_QA' => 'course-legacy-notice-mail-last.json',
        'USOC_SECRETARY_SMTP_QA' => 'usoc-secretary-mail-last.json',
        'DISCOUNT_EVIDENCE_SMTP_QA' => 'discount-evidence-mail-last.json',
        'NOVICE_SECRETARY_SMTP_QA' => 'novice-secretary-mail-last.json',
    ];

    public static function blocked(string $root, string $role, string $code): void
    {
        if (!isset(self::ROLES[$role])) return;
        if (!self::store($root, $role, [
            'started_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'finished_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'environment' => 'development',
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
            'environment' => 'development',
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
                'environment' => 'development',
                'status' => $success ? 'SUCCEEDED' : 'BLOCKED_OR_FAILED',
                'worker_result' => [
                    'ok' => $success,
                    'status' => is_string($state) && preg_match('/^[A-Z0-9_]{1,45}$/D', $state)
                        ? $state : 'UNKNOWN',
                ],
            ];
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
                'scanned_confirmed', 'scanned_denied', 'eligible_messages',
                'enqueued', 'reused', 'review', 'archive_copies',
                'pending', 'deferred', 'inflight', 'failed_existing'] as $key) {
                if (isset($payload[$key]) && is_int($payload[$key])
                    && $payload[$key] >= 0) {
                    $summary['worker_result'][$key] = $payload[$key];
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
            if ($role === 'AEAT_INCIDENT_MAIL') {
                $effectiveEnv = $payload['environment'] ?? null;
                $summary['environment'] = in_array($effectiveEnv,
                    ['development', 'test', 'preproduction', 'production'], true)
                    ? $effectiveEnv : 'unknown';
                // The AEAT sender's "ok" only reports that its invocation
                // completed. It does NOT mean SMTP accepted a message.
                // Drop event IDs, notification UUIDs, addresses and raw errors.
                $mode = ($payload['mode'] ?? null) === 'DRY_RUN' ? 'DRY_RUN'
                    : (($payload['mode'] ?? null) === 'SMTP' ? 'SMTP' : 'UNKNOWN');
                $summary['mode'] = $mode;
                $planned = is_array($payload['plan'] ?? null)
                    ? array_slice($payload['plan'], 0, 25) : [];
                $resolved = is_array($payload['resolutions'] ?? null)
                    ? array_slice($payload['resolutions'], 0, 25) : [];
                $delivery = is_array($payload['delivery'] ?? null)
                    ? array_slice($payload['delivery'], 0, 100) : [];
                $counts = [
                    'incidents_checked' => count($planned),
                    'incidents_queued' => 0,
                    'resolutions_checked' => count($resolved),
                    'resolutions_queued' => 0,
                    'notification_deliveries_checked' => count($delivery),
                    'smtp_sent' => 0,
                    'smtp_ambiguous' => 0,
                    'smtp_accepted_unrecorded' => 0,
                    'failed_pre_send' => 0,
                    'review_required' => 0,
                    'simulated_ready' => 0,
                    'other_no_send' => 0,
                ];
                foreach ($planned as $item) {
                    if (!is_array($item)) continue;
                    if (($item['status'] ?? null) === 'QUEUED') {
                        $counts['incidents_queued']++;
                    } elseif (($item['status'] ?? null) === 'REVIEW_REQUIRED') {
                        $counts['review_required']++;
                    }
                }
                foreach ($resolved as $item) {
                    if (!is_array($item)) continue;
                    if (($item['status'] ?? null) === 'QUEUED') {
                        $counts['resolutions_queued']++;
                    } elseif (($item['status'] ?? null) === 'REVIEW_REQUIRED') {
                        $counts['review_required']++;
                    }
                }
                foreach ($delivery as $item) {
                    if (!is_array($item)) continue;
                    switch ($item['status'] ?? null) {
                        case 'SENT':
                            $counts['smtp_sent']++;
                            break;
                        case 'AMBIGUOUS_REVIEW':
                            $counts['smtp_ambiguous']++;
                            break;
                        case 'ACCEPTED_UNRECORDED_REVIEW':
                            $counts['smtp_accepted_unrecorded']++;
                            break;
                        case 'FAILED_PRE_SEND':
                            $counts['failed_pre_send']++;
                            break;
                        case 'REVIEW_REQUIRED':
                            $counts['review_required']++;
                            break;
                        case 'SIMULATED_READY':
                            $counts['simulated_ready']++;
                            break;
                        default:
                            $counts['other_no_send']++;
                    }
                }
                $summary['worker_result']['mail'] = $counts;
                $summary['planned'] = $counts['incidents_checked'];
                $summary['resolved_planned'] = $counts['resolutions_checked'];
                $summary['delivery_checked'] = $counts['notification_deliveries_checked'];
                $summary['smtp_sent'] = $counts['smtp_sent'];

                $blocked = ($payload['status'] ?? null) === 'BLOCKED';
                $disabled = $success && ($payload['status'] ?? null) === 'DISABLED';
                $needsReview = $counts['review_required'] > 0
                    || $counts['smtp_ambiguous'] > 0
                    || $counts['smtp_accepted_unrecorded'] > 0
                    || $counts['failed_pre_send'] > 0;
                if ($blocked || !$success) {
                    $summary['status'] = $needsReview ? 'REVIEW_REQUIRED' : 'BLOCKED_OR_FAILED';
                    $summary['worker_result']['status'] = $needsReview ? 'REVIEW_REQUIRED'
                        : ($blocked ? 'BLOCKED' : 'FAILED');
                } elseif ($disabled) {
                    $summary['status'] = 'DISABLED';
                    $summary['worker_result']['status'] = 'DISABLED';
                } elseif ($mode === 'DRY_RUN') {
                    $summary['status'] = 'DRY_RUN';
                    $summary['worker_result']['status'] = 'PREVIEW_ONLY';
                } elseif ($counts['smtp_sent'] > 0 && $counts['other_no_send'] > 0) {
                    $summary['status'] = 'PARTIAL_DELIVERY';
                    $summary['worker_result']['status'] = 'SMTP_PARTIAL_ACCEPTANCE';
                } elseif ($counts['smtp_sent'] > 0) {
                    $summary['status'] = 'SUCCEEDED';
                    $summary['worker_result']['status'] = 'SMTP_ACCEPTED';
                } elseif ($counts['incidents_checked'] === 0
                    && $counts['resolutions_checked'] === 0
                    && $counts['notification_deliveries_checked'] === 0) {
                    $summary['status'] = 'IDLE_NO_EMAIL';
                    $summary['worker_result']['status'] = 'NO_MAIL_WORK';
                } else {
                    // Do not call a clean cron run successful SMTP delivery
                    // when no SMTP acknowledgement was recorded.
                    $summary['status'] = 'NO_EMAIL_SENT';
                    $summary['worker_result']['status'] = 'NO_SMTP_ACCEPTED';
                }
                if (!$success) {
                    $code = $payload['reason'] ?? null;
                    if (is_string($code)
                        && preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $code) === 1) {
                        $summary['error_code'] = $code;
                    } elseif (!is_array($data)) {
                        $summary['error_code'] = 'NO_MACHINE_RESULT';
                    }
                }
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
            echo json_encode(['status' => $summary['status'], 'role' => $role],
                JSON_UNESCAPED_SLASHES), PHP_EOL;
        });
        return true;
    }

    private static function store(string $root, string $role, array $report): bool
    {
        $private = $root . '/private';
        $directory = $private . '/logs';
        $target = $directory . '/' . self::ROLES[$role];
        if (!is_dir($private) || is_link($private)
            || realpath($private) !== $private) {
            return false;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0700)
            && !is_dir($directory)) return false;
        if (is_link($directory) || realpath($directory) !== $directory
            || is_link($target)) return false;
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
