<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * JSON-facing representation of the read-only AEAT queue head.
 *
 * FiscalQueueMetricsRepository checks the physical MySQL BIGINT as a PHP
 * integer; serializing that integer as a JSON number can round it in a browser.
 * Keep only the identifier as a decimal string without touching counters or
 * the UC-054 queue readiness/alert policy.
 */
final class AeatQueueHeadJsonProjection
{
    public static function project(?array $head): ?array
    {
        if ($head === null) {
            return null;
        }
        $id = $head['queue_id'] ?? null;
        if (!is_int($id) || $id <= 0) {
            throw new \UnexpectedValueException('Invalid AEAT queue head identifier for JSON.');
        }
        $head['queue_id'] = (string) $id;
        return $head;
    }
}
