<?php

declare(strict_types=1);

/**
 * Exact EUR checkout amounts at the WEB/PAY -> SIF -> Redsys boundary.
 *
 * Do not let an accepted textual decimal pass through float before it is
 * serialized into Redsys DS_MERCHANT_AMOUNT (integer minor units).
 */
final class CheckoutExactMoney
{
    private const MAX_CENTS = 999999999999;

    public static function normalizeRequested(string $input): string
    {
        $input = trim(str_replace(',', '.', $input));
        if (!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $input)) {
            throw new RuntimeException('GROUP_PAYMENT_AMOUNT_INVALID');
        }
        [$euros, $fraction] = array_pad(explode('.', $input, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($fraction, 2, '0');
        if ($cents <= 0) {
            throw new RuntimeException('GROUP_PAYMENT_AMOUNT_INVALID');
        }

        return self::decimal($cents);
    }

    public static function cents(string $amount): int
    {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount)) {
            throw new RuntimeException('CHECKOUT_MONEY_NON_CANONICAL');
        }
        [$euros, $fraction] = explode('.', $amount, 2);

        return (int) $euros * 100 + (int) $fraction;
    }

    public static function decimal(int $cents): string
    {
        if ($cents < 0 || $cents > self::MAX_CENTS) {
            throw new RuntimeException('CHECKOUT_MONEY_OUT_OF_RANGE');
        }

        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
