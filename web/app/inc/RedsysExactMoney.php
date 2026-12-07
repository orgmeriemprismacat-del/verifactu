<?php

declare(strict_types=1);

/**
 * WEB/PAY Redsys checkout amounts must stay decimal strings until the last
 * boundary. No float/round/number_format in the merchant amount path.
 *
 * This helper only checks the transport format. Authoritative amounts,
 * coverage, recipients and permissions are still resolved in SIF.
 */
final class RedsysExactMoney
{
    public static function canonicalizeRequest(string $raw): string
    {
        $raw = trim(str_replace(',', '.', $raw));
        if (!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw new RuntimeException('REDSYS_CHECKOUT_AMOUNT_INVALID');
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $euros = ltrim($euros, '0');
        if ($euros === '') {
            $euros = '0';
        }
        $normalized = $euros . '.' . str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        self::cents($normalized);
        return $normalized;
    }

    public static function cents(string $canonical): int
    {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $canonical)) {
            throw new RuntimeException('REDSYS_CHECKOUT_AMOUNT_NOT_CANONICAL');
        }
        [$euros, $fraction] = explode('.', $canonical, 2);
        $whole = (int) $euros;
        if ($whole > intdiv(PHP_INT_MAX - 99, 100)) {
            throw new RuntimeException('REDSYS_CHECKOUT_AMOUNT_OVERFLOW');
        }
        return ($whole * 100) + (int) $fraction;
    }
}
