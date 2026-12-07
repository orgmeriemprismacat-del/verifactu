<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Pure calculation: no SQL, fiscal writes or rounding. */
final class UsocFundedCourseAmounts
{
    public static function split(string $base, string $discount, string $student = '10.00'): array
    {
        $baseCents = self::cents($base);
        $discountCents = self::cents($discount);
        $studentCents = self::cents($student);
        $contractCents = $baseCents - $discountCents;
        if ($baseCents <= 0 || $discountCents <= 0 || $studentCents !== 1000 || $contractCents <= $studentCents) {
            throw new \InvalidArgumentException('Invalid USOC funded course amounts');
        }
        return [
            'base_amount' => self::amount($baseCents),
            'discount_amount' => self::amount($discountCents),
            'contract_amount' => self::amount($contractCents),
            'student_amount' => self::amount($studentCents),
            'entity_amount' => self::amount($contractCents - $studentCents),
        ];
    }

    private static function cents(string $value): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value)) {
            throw new \InvalidArgumentException('USOC amount must use exact two-decimal notation');
        }
        [$euros, $fraction] = explode('.', $value, 2);
        return ((int) $euros * 100) + (int) $fraction;
    }

    private static function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
