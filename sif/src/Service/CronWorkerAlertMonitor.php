<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only monitor for the sanitized last-run journals of Comvive's readable
 * cron aliases. It never touches payment, fiscal or notification-outbox rows.
 *
 * A separate scheduled invocation is intentional: the monitored workers may
 * terminate via exit(), crash before writing a report, or fail to start.
 * SMTP is injected so the scanner remains independently testable.
 */
final class CronWorkerAlertMonitor
{
    /** @var array<string, string> Report filename => human-readable worker */
    public const REPORTS = [
        'avisos-interns-curs-preparar-cua-last.json' => 'Preparar avisos interns CURS',
        'correus-avisos-interns-curs-last.json' => 'Correus avisos interns CURS',
        'correus-confirmacio-pagament-curs-last.json' => 'Correus confirmacio pagament CURS',
        'correus-confirmacio-pagament-regal-last.json' => 'Correus confirmacio pagament REGAL',
        'correus-descomptes-documentals-last.json' => 'Correus descomptes documentals',
        'correus-docent-novell-last.json' => 'Correus docent novell',
        'correus-factures-manuals-last.json' => 'Correus factures manuals',
        'factures-manuals-preflight-last.json' => 'Preflight factures manuals',
        'factures-manuals-qa-pura-last.json' => 'QA pura factures manuals',
        'correus-incidencies-aeat-last.json' => 'Correus incidencies AEAT',
        'correus-pagaments-denegats-last.json' => 'Correus pagaments denegats',
        'correus-resguards-pack-grup-last.json' => 'Correus resguards PACK/GRUP',
        'correus-validacions-usoc-last.json' => 'Correus validacions USOC',
        'factures-enviar-registres-aeat-lot20-last.json' => 'Factures AEAT lot 20',
        'factures-enviar-registres-aeat-last.json' => 'Factures AEAT individual',
        'factures-generar-pdf-last.json' => 'Generar PDF factures',
        'pagaments-redsys-processar-cua-preflight-last.json' => 'Redsys preflight',
        'pagaments-redsys-processar-cua-run-last.json' => 'Redsys processar cua',
        // FAC044 receipts are host-local, in private/ rather than private/logs/.
        'fac044-course-owner-draft-status.json' => 'FAC044 preparar titularitat (PAY)',
        'fac044-course-owner-accredit-status.json' => 'FAC044 acreditar titularitat (PAY)',
        'fac044-intake-publish-status.json' => 'FAC044 publicar peticions (PAY)',
        'fac044-unallocated-status.json' => 'FAC044 conciliar cobraments (PAY)',
        'fac044-quarantine-status.json' => 'FAC044 conciliar quarantena (PAY)',
        'fac044-gift-principal-status.json' => 'FAC044 conciliar principal REGAL (PAY)',
        'fac044-authority-course-owner-bootstrap-status.json' => 'FAC044 emetre acreditacions (autoritat)',
        'fac044-authority-intake-prepare-bootstrap-status.json' => 'FAC044 preparar peticions (autoritat)',
        'fac044-authority-intake-sign-bootstrap-status.json' => 'FAC044 emetre peticions (autoritat)',
        'fac044-intake-incorporation-status.json' => 'FAC044 incorporar peticions (INTRA)',
    ];

    /**
     * Explicit expected RUN/heartbeat intervals, e.g. "factures-generar-pdf:30".
     * Nothing is assumed to be scheduled just because its code exists.
     *
     * @return array<string, int> Map of report filename to seconds.
     */
    public static function parseExpected(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }
        $expected = [];
        foreach (explode(',', $value) as $piece) {
            $piece = trim($piece);
            if (!preg_match('/^([a-z0-9]+(?:-[a-z0-9]+)*):([1-9][0-9]{0,3})$/D', $piece, $m)) {
                throw new \InvalidArgumentException('WORKER_ALERT_EXPECTED_INVALID');
            }
            $filename = $m[1] . '-last.json';
            if (!isset(self::REPORTS[$filename])) {
                $filename = $m[1] . '-status.json';
            }
            if (!isset(self::REPORTS[$filename]) || isset($expected[$filename])) {
                throw new \InvalidArgumentException('WORKER_ALERT_EXPECTED_UNKNOWN');
            }
            $minutes = (int) $m[2];
            if ($minutes > 10080) {
                throw new \InvalidArgumentException('WORKER_ALERT_EXPECTED_RANGE');
            }
            $expected[$filename] = $minutes * 60;
        }
        return $expected;
    }

    /**
     * Safe status classification. Never exposes exception messages, customer
     * identifiers, SMTP payloads, AEAT XML, file paths or credentials.
     *
     * @return array{code: string, status: string, detail: string}|null
     */
    public static function classify(array $report, int $now, int $stalledSeconds = 1200, bool $expectRun = false): ?array
    {
        $status = self::safeCode($report['status'] ?? null) ?? 'UNKNOWN';
        $result = is_array($report['worker_result'] ?? null) ? $report['worker_result'] : [];
        $reason = self::safeCode($report['error_code'] ?? null)
            ?? self::safeCode($report['reason'] ?? null)
            ?? self::safeCode($result['reason'] ?? null)
            ?? self::safeCode($result['status'] ?? null)
            ?? 'UNKNOWN';

        // The Redsys PREFLIGHT journal uses a distinct read-only schema:
        // it has ok/failed/errors, but deliberately has no status field.
        // Never flag a passing preflight as UNKNOWN_STATUS.
        if (($report['read_only'] ?? null) === true
            && is_bool($report['ok'] ?? null)
            && is_array($report['failed'] ?? null)
            && is_array($report['errors'] ?? null)) {
            if ($report['ok'] === true
                && $report['failed'] === [] && $report['errors'] === []) {
                return null;
            }
            return [
                'code' => self::safeCode($report['error'] ?? null) ?? 'REDSYS_PREFLIGHT_FAILED',
                'status' => 'FAILED',
                'detail' => '',
            ];
        }

        // An explicitly scheduled RUN must not silently become a no-op.
        $nestedStatus = self::safeCode($result['status'] ?? null);
        $inactive = in_array($status, ['DISABLED', 'INSPECT_ONLY', 'DRY_RUN'], true)
            || in_array($nestedStatus, ['DISABLED', 'INSPECT_ONLY', 'DRY_RUN'], true)
            || ($status === 'BLOCKED' && (str_ends_with($reason, '_DISABLED') || $reason === 'DISABLED'));
        if ($expectRun && $inactive) {
            return ['code' => 'EXPECTED_RUN_INACTIVE', 'status' => $status, 'detail' => 'Scheduled RUN did not execute'];
        }
        // Disabled, dry-run and inspect-only are not failures for optional workers.
        if (in_array($status, ['DISABLED', 'INSPECT_ONLY', 'DRY_RUN'], true)
            || ($status === 'BLOCKED' && (str_ends_with($reason, '_DISABLED')
                || $reason === 'DISABLED'))) {
            return null;
        }

        if (in_array($status, ['STARTED', 'RUNNING'], true)) {
            $start = strtotime((string) ($report['started_at_utc'] ?? $report['started_at'] ?? ''));
            if ($start === false) {
                return ['code' => 'INVALID_START_TIME', 'status' => $status, 'detail' => ''];
            }
            if ($start !== false && $start <= $now - $stalledSeconds) {
                return ['code' => 'STALLED', 'status' => $status, 'detail' => 'Execution still in progress'];
            }
            return null;
        }

        $mail = is_array($result['mail'] ?? null) ? $result['mail'] : [];
        $counts = is_array($report['counts'] ?? null) ? $report['counts'] : [];
        $positive = static fn (mixed $v): bool => is_int($v) && $v > 0;

        $code = null;
        $detail = '';
        if (in_array($status, [
            'FAILED', 'BLOCKED', 'BLOCKED_OR_FAILED', 'BATCH_REVIEW',
            'REVIEW_REQUIRED', 'ERROR', 'PARTIAL', 'NO_MACHINE_RESULT', 'INPUT_NOT_PROVISIONED',
        ], true)) {
            $code = $reason !== 'UNKNOWN' ? $reason : $status;
        } elseif (($report['ok'] ?? null) === false
            || ($result['ok'] ?? null) === false) {
            $code = $reason !== 'UNKNOWN' ? $reason : 'WORKER_FAILED';
        } elseif (($result['requires_review'] ?? null) === true
            || in_array(($result['queue_status'] ?? null), ['REVIEW', 'DEAD_LETTER'], true)
            || $positive($result['review'] ?? null)
            || $positive($mail['review'] ?? null)) {
            $code = 'REVIEW_REQUIRED';
        } elseif ($positive($result['failed'] ?? null)
            || $positive($result['rejected'] ?? null)
            || $positive($result['failed_existing'] ?? null)) {
            $code = 'FAILED_ITEMS';
        } elseif ($positive($result['accepted_with_errors'] ?? null)) {
            $code = 'AEAT_ACCEPTED_WITH_ERRORS';
        } elseif ($positive($counts['incidents'] ?? null)) {
            $code = 'REDSYS_INCIDENTS';
        } elseif ($status === 'UNKNOWN') {
            $code = 'UNKNOWN_STATUS';
        }

        if ($code === null) {
            return null;
        }

        // A compact numeric count is useful without exposing business data.
        foreach (['review', 'failed', 'rejected', 'accepted_with_errors'] as $field) {
            if ($positive($result[$field] ?? null)) {
                $detail = $field . '=' . min(99999, $result[$field]);
                break;
            }
        }
        if ($detail === '' && $positive($mail['review'] ?? null)) {
            $detail = 'review=' . min(99999, $mail['review']);
        }
        if ($detail === '' && $positive($counts['incidents'] ?? null)) {
            $detail = 'incidents=' . min(99999, $counts['incidents']);
        }

        return ['code' => $code, 'status' => $status, 'detail' => $detail];
    }

    /**
     * @param array<string, int> $expected
     * @return list<array{file:string,worker:string,code:string,status:string,detail:string,at:string}>
     */
    public static function scan(
        string $logs, int $now, array $expected = [], int $stalledSeconds = 1200
    ): array {
        $found = [];
        foreach (self::REPORTS as $filename => $label) {
            $fac044 = str_starts_with($filename, 'fac044-');
            $path = ($fac044 ? dirname($logs) : $logs) . '/' . $filename;
            $limit = $expected[$filename] ?? null;
            // Legacy draft wrapper may use this fixed private subdirectory.
            if ($filename === 'fac044-course-owner-draft-status.json' && !file_exists($path) && !is_link($path)) {
                $draftDir = dirname($logs) . '/fac044-course-owner';
                if (is_dir($draftDir) && !is_link($draftDir) && realpath($draftDir) === $draftDir) {
                    $path = $draftDir . '/' . $filename;
                }
            }
            $exists = is_file($path) && !is_link($path);
            $modified = $exists ? @filemtime($path) : false;
            $failure = null;
            $at = '';
            if (is_link($path)) {
                $failure = ['code' => 'UNSAFE_REPORT', 'status' => 'INVALID', 'detail' => ''];
            } elseif (!$exists) {
                if ($limit !== null) {
                    $failure = ['code' => 'MISSING_REPORT', 'status' => 'MISSING', 'detail' => ''];
                }
            } elseif (!is_int($modified)) {
                $failure = ['code' => 'UNREADABLE_REPORT', 'status' => 'UNKNOWN', 'detail' => ''];
            } elseif ($limit !== null && $modified < $now - $limit) {
                $failure = ['code' => 'NO_RECENT_RUN', 'status' => 'STALE', 'detail' => ''];
            } else {
                $recent = $modified >= $now - 86400 || $limit !== null;
                $bytes = @file_get_contents($path, false, null, 0, 65537);
                $report = is_string($bytes) && strlen($bytes) <= 65536
                    ? json_decode($bytes, true) : null;
                if (!is_array($report) || array_is_list($report)) {
                    if ($recent) {
                        $failure = ['code' => 'INVALID_REPORT', 'status' => 'INVALID', 'detail' => ''];
                    }
                } else {
                    if ($recent || in_array(($report['status'] ?? null), ['STARTED', 'RUNNING'], true)) {
                        $expectRun = $limit !== null && !str_contains($filename, '-preflight-')
                            && !str_contains($filename, '-qa-pura-');
                        $failure = self::classify($report, $now, $stalledSeconds, $expectRun);
                    }
                    $candidate = (string) ($report['finished_at_utc']
                        ?? $report['checked_at_utc'] ?? $report['started_at_utc'] ?? '');
                    if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D', $candidate)) {
                        $at = $candidate;
                    }
                }
            }
            if ($failure !== null) {
                $found[] = ['file' => $filename, 'worker' => $label,
                    'code' => $failure['code'], 'status' => $failure['status'],
                    'detail' => $failure['detail'],
                    'at' => $at !== '' ? $at : gmdate('Y-m-d\TH:i:s\Z', is_int($modified) ? $modified : $now)];
            }
        }
        return $found;
    }

    /**
     * Serialize concurrent scheduler invocations and remember notifications.
     * A failed SMTP send is NOT marked as sent; next cron retries. Reminder
     * interval defaults to 6 hours for a still-unresolved identical failure.
     *
     * @param callable(list<array<string,string>>):void $send
     * @param array<string,int> $expected
     * @return array<string,mixed>
     */
    public static function run(
        string $root, int $now, callable $send, array $expected = [],
        int $cooldownSeconds = 21600, int $stalledSeconds = 1200
    ): array {
        $base = realpath($root);
        if ($base === false || is_link($root) || !is_dir($base . '/private')
            || is_link($base . '/private')
            || realpath($base . '/private') !== $base . '/private') {
            throw new \RuntimeException('WORKER_ALERT_PRIVATE_UNAVAILABLE');
        }
        $logs = $base . '/private/logs';
        if (!is_dir($logs) && !@mkdir($logs, 0700) && !is_dir($logs)) {
            throw new \RuntimeException('WORKER_ALERT_LOGS_UNAVAILABLE');
        }
        if (is_link($logs) || realpath($logs) !== $logs) {
            throw new \RuntimeException('WORKER_ALERT_LOGS_UNSAFE');
        }

        $lockPath = $logs . '/cron-worker-alert.lock';
        if (is_link($lockPath)) {
            throw new \RuntimeException('WORKER_ALERT_LOCK_UNSAFE');
        }
        $lock = @fopen($lockPath, 'c');
        if (!is_resource($lock)) {
            throw new \RuntimeException('WORKER_ALERT_LOCK_UNAVAILABLE');
        }
        try {
            @chmod($lockPath, 0600);
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return ['ok' => true, 'status' => 'BUSY', 'detected' => 0, 'new' => 0, 'sent' => 0];
            }
            $statePath = $logs . '/cron-worker-alert-state.json';
            if (is_link($statePath)) {
                throw new \RuntimeException('WORKER_ALERT_STATE_UNSAFE');
            }
            $state = [];
            if (is_file($statePath)) {
                $raw = @file_get_contents($statePath, false, null, 0, 65537);
                $parsed = is_string($raw) && strlen($raw) <= 65536
                    ? json_decode($raw, true) : null;
                if (!is_array($parsed) || !isset($parsed['reports'])
                    || !is_array($parsed['reports']) || (array_is_list($parsed['reports'])
                        && $parsed['reports'] !== [])) {
                    throw new \RuntimeException('WORKER_ALERT_STATE_INVALID');
                }
                $state = $parsed['reports'];
            }
            $events = self::scan($logs, $now, $expected, $stalledSeconds);
            $active = [];
            $toSend = [];
            foreach ($events as $event) {
                $file = $event['file'];
                $fingerprint = hash('sha256', $file . '|' . $event['code'] . '|' . $event['status']);
                $previous = is_array($state[$file] ?? null) ? $state[$file] : [];
                // A new error fingerprint has never been notified, even if a
                // different error on the same worker was emailed moments ago.
                $lastSent = ($previous['fingerprint'] ?? null) === $fingerprint
                    ? (int) ($previous['last_sent'] ?? 0) : 0;
                $active[$file] = [
                    'fingerprint' => $fingerprint,
                    'last_sent' => $lastSent,
                ];
                if ($lastSent === 0 || $now - $lastSent >= $cooldownSeconds) {
                    $toSend[] = $event;
                }
            }
            $sent = 0;
            $deliveryStatus = 'NO_NEW_ALERTS';
            if ($toSend !== []) {
                try {
                    $send($toSend);
                    $sent = count($toSend);
                    $deliveryStatus = 'SENT';
                    foreach ($toSend as $event) {
                        $active[$event['file']]['last_sent'] = $now;
                    }
                } catch (\Throwable) {
                    $deliveryStatus = 'SMTP_SEND_FAILED';
                }
            }
            self::atomicJson($statePath, ['reports' => $active]);
            self::atomicJson($logs . '/cron-worker-alert-last.json', [
                'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z', $now),
                'status' => $deliveryStatus,
                'detected' => count($events), 'new' => count($toSend), 'sent' => $sent,
                'workers' => array_values(array_map(
                    static fn (array $event): string => preg_replace('/(?:-last|-status)\.json$/D', '', $event['file']) ?? $event['file'], $events
                )),
            ]);
            return ['ok' => $deliveryStatus !== 'SMTP_SEND_FAILED',
                'status' => $deliveryStatus, 'detected' => count($events),
                'new' => count($toSend), 'sent' => $sent];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function safeCode(mixed $value): ?string
    {
        return is_string($value)
            && preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $value) === 1
            ? $value : null;
    }

    private static function atomicJson(string $target, array $value): void
    {
        if (is_link($target)) {
            throw new \RuntimeException('WORKER_ALERT_TARGET_UNSAFE');
        }
        $temp = dirname($target) . '/.worker-alert-' . bin2hex(random_bytes(8));
        try {
            $bytes = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            $handle = @fopen($temp, 'x');
            if (!is_resource($handle)) {
                throw new \RuntimeException('WORKER_ALERT_WRITE_FAILED');
            }
            try {
                @chmod($temp, 0600);
                if (fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle)) {
                    throw new \RuntimeException('WORKER_ALERT_WRITE_FAILED');
                }
            } finally {
                fclose($handle);
            }
            if (!@rename($temp, $target)) {
                throw new \RuntimeException('WORKER_ALERT_WRITE_FAILED');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
