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

        // Missing or malformed queue metrics must never produce a green preflight.
        foreach (['DEAD_LETTER', 'REVIEW'] as $status) {
            if (!array_key_exists($status, $counts)
                || !is_int($counts[$status]) && !(is_string($counts[$status]) && ctype_digit($counts[$status]))
                || (int) $counts[$status] < 0
            ) {
                throw new \\InvalidArgumentException('Invalid AEAT queue status count.');
            }
        }
        foreach (['due', 'stale_locks'] as $field) {
            if (!array_key_exists($field, $metrics)
                || !is_int($metrics[$field]) && !(is_string($metrics[$field]) && ctype_digit($metrics[$field]))
                || (int) $metrics[$field] < 0
            ) {
                throw new \\InvalidArgumentException('Invalid AEAT queue metric.');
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
}
