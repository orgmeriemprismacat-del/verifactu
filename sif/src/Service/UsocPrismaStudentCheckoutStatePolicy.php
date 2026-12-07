<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Reject a denied UC019 enrollment before a caller can downgrade its price rule. */
final class UsocPrismaStudentCheckoutStatePolicy
{
    public const ORDINARY = 'ORDINARY_AP';
    public const DENIED_USOC = 'DENIED_USOC_AP';

    public static function resolve(array $enrollment, mixed $ruleVersion): string
    {
        if (!is_string($ruleVersion) || $ruleVersion === '') {
            throw SifException::conflict('Alumne PrisMa requires a named authoritative price rule');
        }
        $type = self::state($enrollment['TIPUS_DESC'] ?? null);
        $validation = self::state($enrollment['VALID_DESC'] ?? null);
        if ($type !== 1) {
            throw SifException::conflict('Alumne PrisMa checkout requires TYPE 1');
        }
        $frozenDenial = $ruleVersion === UsocDeniedPrismaStudentDecisionPolicy::RULE_VERSION;
        if ($validation === 2 && $frozenDenial) {
            if (!array_key_exists('USOC_PAYMENT_MODEL', $enrollment)
                || $enrollment['USOC_PAYMENT_MODEL'] !== null
                || trim((string) ($enrollment['ENTITAT'] ?? '')) !== '') {
                throw SifException::conflict('Denied USOC AP checkout still has an entity payer');
            }
            return self::DENIED_USOC;
        }
        if ($validation === 1 && !$frozenDenial) {
            return self::ORDINARY;
        }
        throw SifException::conflict('Alumne PrisMa checkout state and price proof do not match');
    }

    private static function state(mixed $raw): int
    {
        if (is_int($raw) && $raw >= 0 && $raw <= 9) return $raw;
        if (is_string($raw) && $raw !== '' && ctype_digit($raw)) {
            $value = ltrim($raw, '0');
            if ($value === '') return 0;
            if (strlen($value) === 1) return (int) $value;
        }
        throw SifException::conflict('Malformed Alumne PrisMa discount state');
    }
}
