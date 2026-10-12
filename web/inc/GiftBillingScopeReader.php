<?php
declare(strict_types=1);

/** Read the fiscal recipient and price from the authoritative gift table. */
final class GiftBillingScopeReader
{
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
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw new RuntimeException('GIFT_AUTHORITATIVE_AMOUNT_INVALID');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $amount = $whole . '.' . str_pad($fraction, 2, '0');
        if ($amount === '0.00') throw new RuntimeException('GIFT_AMOUNT_ZERO');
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
