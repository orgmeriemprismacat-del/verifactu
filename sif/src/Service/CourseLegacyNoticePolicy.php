<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * The original realitzaPagamentAutomatic.php sends several DIFFERENT notices.
 * This pure role registry never sends SMTP or stores secrets. The payer's own
 * accepted fiscal email is owned by COURSE_PAYMENT_CONFIRMED (not repeated).
 */
final class CourseLegacyNoticePolicy
{
    private const ACCEPTED = [
        'COURSE_TPV_GESTIO' => ['GESTIO', 'gestio@prisma.cat'],
        'COURSE_TPV_SUPORT' => ['SUPORT', 'suport.informatic@prisma.cat'],
        'COURSE_TPV_RESGUARD' => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
    ];
    private const DEBT = ['COURSE_TPV_MOROSITAT' => ['SECRETARIA', 'secretaria@prisma.cat']];
    private const DENIED = [
        'COURSE_TPV_DENEGAT_GESTIO' => ['GESTIO', 'gestio@prisma.cat'],
        'COURSE_TPV_DENEGAT_RESGUARD' => ['RESGUARD', 'resguard.gestio@formacio.prisma.cat'],
        'COURSE_TPV_DENEGAT_COMPRADOR' => ['COMPRADOR', null],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::ACCEPTED + self::DEBT + self::DENIED);
    }

    public static function eventFor(string $code): string
    {
        if (isset(self::ACCEPTED[$code]) || isset(self::DEBT[$code])) return 'ACCEPTED';
        if (isset(self::DENIED[$code])) return 'DENIED';
        throw SifException::validation('Unsupported legacy course notice');
    }

    /** @return array{type:string,email:string} */
    public static function recipient(string $code, array $signedSnapshot): array
    {
        $entry = (self::ACCEPTED + self::DEBT + self::DENIED)[$code] ?? null;
        if (!is_array($entry)) throw SifException::validation('Legacy course notice role invalid');
        [$type, $address] = $entry;
        if ($address === null) {
            // The rejected payment has no fiscal invoice/CHARGE. The original
            // buyer's email is the frozen enrollment contact, never a live WEB
            // lookup or untrusted request parameter.
            $address = $signedSnapshot['inscription']['CORREU'] ?? null;
        }
        if (!is_string($address)) throw SifException::conflict('Legacy course recipient unavailable');
        $address = strtolower(trim($address));
        if (strlen($address) > 190 || !filter_var($address, FILTER_VALIDATE_EMAIL)
            || strpbrk($address, "\r\n") !== false) {
            throw SifException::conflict('Legacy course recipient invalid');
        }
        return ['type' => $type, 'email' => $address];
    }

    public static function debtPaid(array $signedSnapshot, array $sourcePayload): bool
    {
        $originalStatus = $signedSnapshot['inscription']['INSC CURS'] ?? null;
        if ($originalStatus !== 'M') return false;
        if (($sourcePayload['payment_status'] ?? null) !== 'PAID') return false;
        return ($sourcePayload['remaining_after'] ?? null) === '0.00';
    }

    /** @return list<string> */
    public static function forAccepted(array $signedSnapshot, array $payload): array
    {
        $codes = array_keys(self::ACCEPTED);
        if (self::debtPaid($signedSnapshot, $payload)) {
            $codes[] = 'COURSE_TPV_MOROSITAT';
        }
        return $codes;
    }

    /** @return list<string> */
    public static function forDenied(): array
    {
        return array_keys(self::DENIED);
    }

    public static function key(string $code, string $order): string
    {
        if (!in_array($code, self::codes(), true)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw SifException::validation('Invalid legacy notice idempotency key');
        }
        return 'NOTIFY|COURSE_LEGACY|' . $code . '|ORDER:' . $order;
    }

    /**
     * A local SIF/MySQL wall-clock cutoff is mandatory for the DEV migration.
     * Invalid calendar dates must not silently roll over to a different day.
     */
    public static function validCutoff(string $cutoff): bool
    {
        if (preg_match(
            '/^20\\d\\d-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\\d|3[01]) (?:[01]\\d|2[0-3]):[0-5]\\d:[0-5]\\d$/D',
            $cutoff
        ) !== 1) {
            return false;
        }
        $date = \\DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s', $cutoff, new \\DateTimeZone('Europe/Madrid')
        );
        return $date instanceof \\DateTimeImmutable
            && $date->format('Y-m-d H:i:s') === $cutoff;
    }

    /**
     * An original message and its payment intent must BOTH predate neither
     * the rollout nor any manual recovery of an older financial operation.
     */
    public static function createdAfterCutoff(mixed $createdAt, string $cutoff): bool
    {
        return self::validCutoff($cutoff)
            && is_string($createdAt)
            && preg_match(
                '/^20\\d\\d-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\\d|3[01]) (?:[01]\\d|2[0-3]):[0-5]\\d:[0-5]\\d(?:\\.\\d{1,6})?$/D',
                $createdAt
            ) === 1
            && substr($createdAt, 0, 19) >= $cutoff;
    }

    public static function isValidMoney(mixed $amount): bool
    {
        return (is_string($amount) || is_int($amount))
            && preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', (string) $amount) === 1;
    }

    public static function cents(mixed $value): int
    {
        if (!self::isValidMoney($value)) {
            throw SifException::validation('Invalid immutable course notice amount');
        }
        [$whole,$part] = array_pad(explode('.', (string) $value, 2),2,'');
        return (int)$whole*100+(int)str_pad($part,2,'0');
    }
}
