<?php

namespace Prisma\Sif\Service;

/**
 * Operational alerts for the AEAT queue. This is not AEAT acceptance evidence
 * and never authorizes a resend of a job held for human review.
 */
final class AeatQueueOperationalAlerts
{
    public function evaluate(array $metrics, int $deadLetterThreshold = 1, int $dueThreshold = 100): array
    {
        if ($deadLetterThreshold < 1 || $dueThreshold < 1) {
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

        $alerts = [];
        if ((int) ($counts['DEAD_LETTER'] ?? 0) >= $deadLetterThreshold) {
            $alerts[] = 'DEAD_LETTER_THRESHOLD';
        }
        // A REVIEW hold can block the ordered fiscal chain even with zero due jobs.
        if ((int) ($counts['REVIEW'] ?? 0) > 0) {
            $alerts[] = 'AEAT_REVIEW_REQUIRED';
        }
        if ((int) ($metrics['due'] ?? 0) >= $dueThreshold) {
            $alerts[] = 'DUE_QUEUE_THRESHOLD';
        }
        if ((int) ($metrics['stale_locks'] ?? 0) > 0) {
            $alerts[] = 'STALE_WORKER_LOCK';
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
