<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Clock for the existing Redsys callback queue DATETIME columns.
 *
 * Queue rows use MySQL CURRENT_TIMESTAMP, whose wall time is determined by
 * the SIF database session. PHP CLI may have a different default timezone.
 * The worker must compare/store queue dates in exactly that same wall time.
 *
 * The UTC timezone below is deliberately a fixed-arithmetic container for a
 * timezone-less MySQL DATETIME string; this is NOT a claim that the returned
 * wall time denotes an actual UTC instant. Do not use it for bank-intent TTL,
 * fiscal issue dates or other real instants (which have separate contracts).
 *
 * A future UTC migration must normalize historical queue rows atomically with
 * the writer/reader cutover. Changing the session timezone alone is unsafe.
 */
final class RedsysCallbackQueueClock
{
    public static function now(\PDO $db): \DateTimeImmutable
    {
        $statement = $db->query('SELECT NOW()');
        $raw = $statement === false ? false : $statement->fetchColumn();

        if (!is_string($raw)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $raw) !== 1
        ) {
            throw new \RuntimeException('REDSYS_CALLBACK_QUEUE_DB_CLOCK_UNAVAILABLE');
        }

        $wallTime = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $raw,
            new \DateTimeZone('UTC')
        );
        if (!$wallTime instanceof \DateTimeImmutable
            || $wallTime->format('Y-m-d H:i:s') !== $raw
        ) {
            throw new \RuntimeException('REDSYS_CALLBACK_QUEUE_DB_CLOCK_INVALID');
        }

        return $wallTime;
    }
}
