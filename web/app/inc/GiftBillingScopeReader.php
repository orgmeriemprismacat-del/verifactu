<?php
declare(strict_types=1);

/** Read the fiscal recipient and price from the authoritative gift table. */
final class GiftBillingScopeReader
{
    /** The WEB/PAY boundary must use the same exact cents as the SIF source. */
    public static function canonicalAmount(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException('GIFT_AUTHORITATIVE_AMOUNT_INVALID');
        }
        $raw = trim((string) $value);
        if (!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw new RuntimeException('GIFT_AUTHORITATIVE_AMOUNT_INVALID');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        if ($cents <= 0) {
            throw new RuntimeException('GIFT_AMOUNT_ZERO');
        }
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function read(mysqli $db, int $giftId): array
    {
        if ($giftId <= 0) throw new RuntimeException('GIFT_CHECKOUT_ID_INVALID');
        $stmt = $db->prepare(
            'SELECT ID, IMPORT, CODI, NOM_CURS, NOMC, NIFC, MAILC, ADRECAC, POBLEC, CPC, FACT_REL
             FROM regal WHERE ID = ? LIMIT 2'
        );
        if (!$stmt) throw new RuntimeException('GIFT_CHECKOUT_QUERY_UNAVAILABLE');
        $stmt->bind_param('i', $giftId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows !== 1) {
            $stmt->close();
            throw new RuntimeException('GIFT_NOT_FOUND_OR_DUPLICATED');
        }
        $stmt->bind_result($id, $value, $code, $title, $name, $nif, $email, $address, $city, $cp, $invoice);
        $stmt->fetch();
        $stmt->close();
        if ((int) $id !== $giftId || ($invoice !== null && trim((string) $invoice) !== '' && trim((string) $invoice) !== '0') || trim((string) $code) === '') {
            throw new RuntimeException('GIFT_ALREADY_ISSUED_OR_INVALID');
        }
        $amount = self::canonicalAmount($value);
        return [
            'gift_scope' => [
                'gift_id' => $giftId,
                'amount' => $amount,
                'code_sha256' => hash('sha256', trim((string) $code)),
            ],
            'amount' => $amount,
            'title' => (string) $title,
            'billing' => [
                'name' => (string) $name,
                'nif' => (string) $nif,
                'address' => (string) $address,
                'cp' => (string) $cp,
                'city' => (string) $city,
                'province' => '',
                'country' => 'ES',
                'email' => (string) $email,
            ],
        ];
    }
}
