<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC017: one calendar year from the confirmed purchase.
 * DATA_MOVIMENT follows the existing SIF Madrid wall-clock convention;
 * EXPIRES_AT is UTC, like the entitlement repository.
 * Anniversary is exclusive; clamp Feb 29 to the last day of February.
 */
final class GiftValidityPolicy
{
    public static function expiryFromMovement(mixed $value, ?string $verifiedReceiptDate = null): string
    {
        if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?$/D', $value, $m)) {
            throw SifException::conflict('Original gift purchase date unavailable');
        }
        $zone = new \DateTimeZone('Europe/Madrid');
        $canonical = $m[1];
        if ($verifiedReceiptDate !== null && $canonical !== $verifiedReceiptDate) {
            throw SifException::conflict('Gift purchase date differs from verified bank receipt');
        }
        $paid = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $canonical, $zone);
        if ($paid === false || $paid->format('Y-m-d H:i:s') !== $canonical || (int)$paid->format('Y') < 1000 || (int)$paid->format('Y') >= 9999) {
            throw SifException::conflict('Original gift purchase date invalid');
        }
        // The autumn overlap lacks an offset in the SQL value. Use the
        // earlier occurrence for the expiry (never extend by an extra hour).
        $year = (int)$paid->format('Y') + 1;
        $month = (int)$paid->format('m');
        $day = (int)$paid->format('d');
        $targetMonth = $paid->setDate($year, $month, 1);
        $day = min($day, (int)$targetMonth->format('t'));
        $target = sprintf('%04d-%02d-%02d %s', $year, $month, $day, $paid->format('H:i:s'));
        $anniversary = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $target, $zone);
        if ($anniversary === false) throw SifException::conflict('Gift anniversary unavailable');
        // If a wall clock hour is repeated, select its first instant.
        $wall = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $target, new \DateTimeZone('UTC'));
        $candidates = [];
        foreach ($zone->getTransitions($wall->getTimestamp()-86400, $wall->getTimestamp()+86400) as $transition) {
            $candidate = (new \DateTimeImmutable('@'.($wall->getTimestamp()-$transition['offset'])))->setTimezone($zone);
            if ($candidate->format('Y-m-d H:i:s') === $target) $candidates[] = $candidate->getTimestamp();
        }
        if ($candidates !== []) $anniversary = new \DateTimeImmutable('@'.min($candidates));
        // A spring-forward nonexistent anniversary follows PHP's local
        // normalization to the next valid time, documented for QA.
        return $anniversary->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** Read an exact committed payment/allocation, not issue or migration time. */
    public static function fromCommittedCharge(\PDO $db, string $payment, string $invoice, string $amount, ?string $verifiedReceiptDate = null): string
    {
        $stmt = $db->prepare("SELECT p.DATA_MOVIMENT, p.IMPORT, pa.IMPORT_ASSIGNAT
            FROM payment_transaction p JOIN payment_allocation pa ON pa.UUID_PAYMENT=p.UUID_PAYMENT
            WHERE p.UUID_PAYMENT=? AND pa.UUID_FACTURA=? AND p.TIPUS_MOVIMENT='CHARGE'
            AND p.ESTAT='CONFIRMED' AND pa.TIPUS_ASSIGNACIO='INVOICE_PAYMENT'");
        if (!$stmt || !$stmt->execute([$payment,$invoice])) throw SifException::unavailable('Gift purchase date evidence unavailable');
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1 || !is_string($rows[0]['IMPORT']??null) || !is_string($rows[0]['IMPORT_ASSIGNAT']??null)
            || \Prisma\Sif\Domain\DecimalAmount::cents($rows[0]['IMPORT']) !== \Prisma\Sif\Domain\DecimalAmount::cents($amount)
            || \Prisma\Sif\Domain\DecimalAmount::cents($rows[0]['IMPORT_ASSIGNAT']) !== \Prisma\Sif\Domain\DecimalAmount::cents($amount)) {
            throw SifException::conflict('Gift purchase payment evidence mismatch');
        }
        return self::expiryFromMovement($rows[0]['DATA_MOVIMENT']??null, $verifiedReceiptDate);
    }

    public static function isUnavailable(mixed $expiry, ?\DateTimeImmutable $now = null): bool
    {
        if (!is_string($expiry) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D',$expiry)) return true;
        $base=substr($expiry,0,19);
        $utc=new \DateTimeZone('UTC');
        $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$base,$utc);
        if ($parsed===false || $parsed->format('Y-m-d H:i:s')!==$base || (int)$parsed->format('Y')<1000) return true;
        $now ??= new \DateTimeImmutable('now',$utc);
        return new \DateTimeImmutable($expiry,$utc) <= $now;
    }
}
