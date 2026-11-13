<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use DateTimeImmutable;
use DateTimeZone;
use Prisma\Sif\Exception\SifException;

/**
 * Fiscal operation date is a DATE, not the issuing timestamp.
 *
 * For a confirmed advance it is the authenticated receipt day. A payment
 * received after a service starts is not automatically the service date.
 * Never infer a date from a callback arrival time or from a course start.
 */
final class InvoiceOperationDate
{
    public static function normalize(mixed $value, DateTimeImmutable $issuedAt): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw SifException::validation('Invalid fiscal operation date: YYYY-MM-DD required');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Europe/Madrid'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw SifException::validation('Invalid fiscal operation calendar date');
        }
        if ($value > $issuedAt->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Y-m-d')) {
            throw SifException::validation('Fiscal operation date cannot follow invoice issue date');
        }
        return $value;
    }

    /**
     * Only call for a confirmed ADVANCE, using payment.movement_date derived
     * from the signature-validated Redsys DS_DATE/DS_HOUR envelope.
     */
    public static function fromConfirmedAdvance(mixed $movementDate): string
    {
        if (!is_string($movementDate)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $movementDate) !== 1) {
            throw SifException::validation('Advance requires verified receipt timestamp');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $movementDate, new DateTimeZone('Europe/Madrid'));
        if ($date === false || $date->format('Y-m-d H:i:s') !== $movementDate) {
            throw SifException::validation('Invalid verified advance receipt timestamp');
        }
        return substr($movementDate, 0, 10);
    }
}
