<?php

namespace Prisma\Sif\Service;

/**
 * Operational alerts for the AEAT queue. This is not AEAT acceptance evidence
 * and never authorizes a resend of a job held for human review.
 */
final class AeatQueueOperationalAlerts
{
    /** Parse an explicitly configured alert threshold without silently defaulting "0". */
    public static function positiveThreshold(string|false $raw, int $default): int
    {
        if ($default < 1) {
            throw new \InvalidArgumentException('Invalid default AEAT threshold.');
        }
        if ($raw === false) {
            return $default;
        }
        if ($raw === '' || !ctype_digit($raw)) {
            throw new \InvalidArgumentException('Invalid AEAT operational threshold.');
        }
        $digits = ltrim($raw, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw new \InvalidArgumentException('Invalid AEAT operational threshold.');
        }

        return (int) $digits;
    }

    /**
     * The read-only stale-lock snapshot rejects thresholds below 60 seconds.
     * Validate the operational override at the CLI/API boundary as configuration,
     * before any SQL or fiscal queue access; do not silently default "0".
     */
    public static function staleLockSeconds(string|false $raw, int $default = 900): int
    {
        $seconds = self::positiveThreshold($raw, $default);
        if ($seconds < 60) {
            throw new \InvalidArgumentException('AEAT stale lock threshold must be at least 60 seconds.');
        }

        return $seconds;
    }

    public function evaluate(array $metrics, int $deadLetterThreshold = 1, int $dueThreshold = 100, int $maxAttempts = 3, bool $aeatEnabled = true): array
    {
        if ($deadLetterThreshold < 1 || $dueThreshold < 1 || $maxAttempts < 1) {
            throw new \InvalidArgumentException('AEAT alert thresholds must be positive.');
        }

        $counts = $metrics['counts'] ?? [];
        if (!is_array($counts)) {
            throw new \InvalidArgumentException('Invalid AEAT queue metrics.');
        }

        // The metrics repository always supplies all six statuses. A missing
        // or unknown state can conceal the chain head from the operational gate.
        $statuses = ['PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'SENT', 'DEAD_LETTER'];
        if (array_diff(array_keys($counts), $statuses) !== []) {
            throw new \InvalidArgumentException('Unknown AEAT queue status.');
        }
        foreach ($statuses as $status) {
            if (!array_key_exists($status, $counts) || !$this->isNonNegativeCounter($counts[$status])) {
                throw new \InvalidArgumentException('Invalid AEAT queue status count.');
            }
        }
        foreach (['due', 'stale_locks'] as $field) {
            if (!array_key_exists($field, $metrics) || !$this->isNonNegativeCounter($metrics[$field])) {
                throw new \InvalidArgumentException('Invalid AEAT queue metric.');
            }
        }

        // Historical DEAD_LETTER rows remain visible. Only a verified,
        // durably approved correction removes their scheduling block. Older
        // callers without this projection conservatively count all as unresolved.
        $unresolved = (int) $counts['DEAD_LETTER'];
        if (array_key_exists('resolved_terminal', $metrics)
            || array_key_exists('unresolved_dead_letter', $metrics)) {
            if (!array_key_exists('resolved_terminal', $metrics)
                || !array_key_exists('unresolved_dead_letter', $metrics)
                || !$this->isNonNegativeCounter($metrics['resolved_terminal'])
                || !$this->isNonNegativeCounter($metrics['unresolved_dead_letter'])
                || (int) $metrics['resolved_terminal'] > (int) $counts['DEAD_LETTER']
                || (int) $metrics['unresolved_dead_letter']
                    !== (int) $counts['DEAD_LETTER'] - (int) $metrics['resolved_terminal']) {
                throw new \InvalidArgumentException('Invalid AEAT terminal resolution counters.');
            }
            $unresolved = (int) $metrics['unresolved_dead_letter'];
        }

        // Only PROVEN terminal rejections may be continued for delivery.
        // They remain unresolved fiscal incidents, so "unresolved_dead_letter"
        // deliberately does not fall to zero. New metrics expose the separate
        // blocking count. Legacy callers without both fields fail closed.
        $blocking = $unresolved;
        if (array_key_exists('continued_terminal', $metrics)
            || array_key_exists('blocked_terminal', $metrics)) {
            if (!array_key_exists('continued_terminal', $metrics)
                || !array_key_exists('blocked_terminal', $metrics)
                || !$this->isNonNegativeCounter($metrics['continued_terminal'])
                || !$this->isNonNegativeCounter($metrics['blocked_terminal'])
                || (int) $metrics['continued_terminal'] > $unresolved
                || (int) $metrics['blocked_terminal'] !==
                    $unresolved - (int) $metrics['continued_terminal']) {
                throw new \InvalidArgumentException('Invalid AEAT terminal continuation counters.');
            }
            $blocking = (int) $metrics['blocked_terminal'];
        }

        // Independent SELECTs may straddle a concurrent claim/recovery. Use
        // the ordered head conservatively as well as the aggregate counters.
        if (!array_key_exists('head', $metrics) || (!is_array($metrics['head']) && $metrics['head'] !== null)) {
            throw new \InvalidArgumentException('Invalid AEAT fiscal queue head.');
        }
        $headStatus = null;
        $headAttempts = null;
        if ($metrics['head'] !== null) {
            $head = $metrics['head'];
            if (!array_key_exists('queue_id', $head)
                || !$this->isNonNegativeCounter($head['queue_id'])
                || (int) $head['queue_id'] < 1
                || !array_key_exists('attempts', $head)
                || !$this->isNonNegativeCounter($head['attempts'])
                || !isset($head['status'])
                || !is_string($head['status'])
                || !in_array($head['status'], ['PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'DEAD_LETTER'], true)
                || !array_key_exists('next_retry_at', $head)
                || ($head['next_retry_at'] !== null && !is_string($head['next_retry_at']))
                || !array_key_exists('locked_at', $head)
                || ($head['locked_at'] !== null && !is_string($head['locked_at']))
            ) {
                throw new \InvalidArgumentException('Invalid AEAT fiscal queue head.');
            }
            $headStatus = $head['status'];
            $headAttempts = (int) $head['attempts'];
        }

        if (!array_key_exists('flow_control_hold', $metrics)
            || !is_bool($metrics['flow_control_hold'])) {
            throw new \InvalidArgumentException('Invalid AEAT flow-control state.');
        }

        $alerts = [];
        $deadLetterCount = max($blocking, $headStatus === 'DEAD_LETTER' ? 1 : 0);
        if ($deadLetterCount >= $deadLetterThreshold) {
            $alerts[] = 'DEAD_LETTER_THRESHOLD';
        } elseif ($headStatus === 'DEAD_LETTER') {
            // Even when the aggregate alert threshold is deliberately higher
            // than 1, the serial worker cannot pass a DEAD_LETTER chain head.
            // The threshold still controls aggregate alerting, not chain safety.
            $alerts[] = 'AEAT_DEAD_LETTER_HEAD_BLOCKED';
        }
        // A REVIEW hold blocks the chain even with due=0. The head catches a
        // transition to REVIEW after the aggregate counts were fetched.
        if ((int) $counts['REVIEW'] > 0 || $headStatus === 'REVIEW') {
            $alerts[] = 'AEAT_REVIEW_REQUIRED';
        }
        // SerialWorker exhausts a PENDING/RETRY chain head before SOAP when
        // previous attempts already reach the configured maximum.
        if (in_array($headStatus, ['PENDING', 'RETRY'], true) && $headAttempts >= $maxAttempts) {
            $alerts[] = 'AEAT_HEAD_ATTEMPTS_EXHAUSTED';
        }
        if ($aeatEnabled) {
            if ((int) $metrics['due'] >= $dueThreshold) {
                $alerts[] = 'DUE_QUEUE_THRESHOLD';
            }
        } else {
            // Suppress only the ordinary backlog threshold. A paused snapshot
            // must explicitly prove the prior-attempt counters are available.
            foreach (['previously_attempted_pending', 'unreconciled_attempts'] as $field) {
                if (!array_key_exists($field, $metrics) || !$this->isNonNegativeCounter($metrics[$field])) {
                    throw new \InvalidArgumentException('Invalid paused AEAT queue metric.');
                }
            }
            if ((int) $metrics['previously_attempted_pending'] > 0
                || (int) $counts['RETRY'] > 0
                || $headStatus === 'RETRY'
                || ($headStatus === 'PENDING' && $headAttempts > 0)) {
                $alerts[] = 'AEAT_PREVIOUS_ATTEMPT_PENDING';
            }
            if ((int) $metrics['unreconciled_attempts'] > 0) {
                $alerts[] = 'AEAT_ATTEMPT_RECONCILIATION_REQUIRED';
            }
            if ((int) $counts['PROCESSING'] > 0 || $headStatus === 'PROCESSING') {
                $alerts[] = 'AEAT_PROCESSING_DURING_PAUSE';
            }
        }
        if ((int) ($metrics['stale_locks'] ?? 0) > 0) {
            $alerts[] = 'STALE_WORKER_LOCK';
        }
        if ($metrics['flow_control_hold']) {
            $alerts[] = 'AEAT_FLOW_CONTROL_HOLD';
        }

        return $alerts;
    }

    private function isNonNegativeCounter(mixed $value): bool
    {
        if (is_int($value)) {
            return $value >= 0;
        }
        if (!is_string($value) || $value === '' || !ctype_digit($value)) {
            return false;
        }

        // PDO may return decimal strings. Reject overflow rather than silently
        // saturating to PHP_INT_MAX when checking operational alert thresholds.
        $digits = ltrim($value, '0');
        if ($digits === '') {
            return true;
        }
        $max = (string) PHP_INT_MAX;

        return strlen($digits) < strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) <= 0);
    }
}
