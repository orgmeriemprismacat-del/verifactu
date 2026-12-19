<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Validate FAC044's actual settlement event. Never creates or alters a settlement. */
final class RefundRegistrationSettlementProof
{
    public static function assertMatches(?array $row, string $pendingCase, string $payment,
        int $cents, ?int $reservationVersion): void
    {
        $version = $row['version'] ?? null;
        if ($row === null || ($row['case_id'] ?? null) !== $pendingCase
            || ($row['uuid_payment'] ?? null) !== $payment
            || !self::positiveInteger($row['cents'] ?? null)
            || (string) $row['cents'] !== (string) $cents
            || !self::positiveInteger($version) || (int) $version > 4294967295
            || ($reservationVersion !== null && ($reservationVersion < 1 || (int) $version <= $reservationVersion))
            || !in_array($row['action_name'] ?? null, ['PARTIAL', 'COMPLETED'], true)) {
            throw SifException::conflict('Refund projection requires its exact reconciled settlement event');
        }
    }

    private static function positiveInteger(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && preg_match('/^[1-9][0-9]{0,11}$/D', (string) $value) === 1;
    }
}
