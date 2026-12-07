<?php
declare(strict_types=1);

/** Classificació per ID_FUNCIO de la BD, no pel títol o el registre ID. */
final class IntranetHomeTopic
{
    public static function forFunctionId(int $id): string
    {
        return match ($id) {
            1, 2, 3 => 'academic',
            5, 6, 16 => 'campus',
            7, 8 => 'reports',
            9 => 'enrollment',
            10, 11 => 'images',
            13, 14 => 'data',
            15 => 'discounts',
            17, 19, 20, 21 => 'payments',
            18 => 'withdrawals',
            23 => 'developer',
            24, 25, 26 => 'marketing',
            default => 'general',
        };
    }
}
