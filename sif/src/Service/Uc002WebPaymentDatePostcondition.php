<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * WEB projection must not report success if the payment date was lost.
 * Existing dates are retained by the legacy CASE expression; a new date may
 * be stored as DATE or DATETIME depending on the approved WEB schema.
 */
final class Uc002WebPaymentDatePostcondition
{
    public static function assert(mixed $before, mixed $after, bool $fullyPaid, mixed $movementDate): void
    {
        if (($before !== null && !is_string($before))
            || ($after !== null && !is_string($after))) {
            throw SifException::conflict('WEB payment date has an invalid type');
        }
        if (!$fullyPaid || ($before !== null && $before !== '')) {
            if ($before !== $after) {
                throw SifException::conflict('WEB payment date changed without authorization');
            }
            return;
        }
        if ($movementDate === null) {
            // An enrollment with zero net due may have no assigned movement.
            // It does not fabricate a date for a nonexistent transfer.
            if ($after !== null && $after !== '') {
                throw SifException::conflict('WEB payment date created without a confirmed movement');
            }
            return;
        }
        if (!is_string($movementDate)
            || preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $movementDate) !== 1
            || !is_string($after)
            || preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $after) !== 1
            || substr($after, 0, 10) !== substr($movementDate, 0, 10)) {
            throw SifException::conflict('WEB payment date was not persisted for the confirmed movement');
        }
    }
}
