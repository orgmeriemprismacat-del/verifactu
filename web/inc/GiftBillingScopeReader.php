<?php

declare(strict_types=1);

/** Server-side legacy gift lookup for pre-Redsys PAY confirmation. */
final class GiftBillingScopeReader
{
    public static function read(mysqli $db, int $giftId): array
    {
        if ($giftId < 1) throw new RuntimeException('GIFT_ID_INVALID');
        $stmt = $db->prepare(
            'SELECT ID, NOM_CURS, NOMC, NIFC, MAILC, ADRECAC, POBLEC, CPC, CODI, IMPORT, FACT_REL
               FROM regal WHERE ID = ? LIMIT 2'
        );
        if (!$stmt) throw new RuntimeException('GIFT_BILLING_LOOKUP_FAILED');
        $stmt->bind_param('i', $giftId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows !== 1) {
            $stmt->close();
            throw new RuntimeException('GIFT_NOT_FOUND_OR_AMBIGUOUS');
        }
        $stmt->bind_result($id, $course, $buyer, $nif, $mail, $address, $city, $postcode, $code, $total, $factRel);
        $stmt->fetch();
        $stmt->close();
        if ((int) $id !== $giftId || trim((string) $code) === ''
            || ($factRel !== null && $factRel !== '' && is_numeric($factRel) && (int) $factRel > 0)) {
            throw new RuntimeException('GIFT_ALREADY_INVOICED_OR_INCOMPLETE');
        }
        $amount = self::money((string) $total);
        return [
            'gift_scope' => ['gift_id' => $giftId, 'amount' => $amount],
            'billing' => [
                'name' => (string) $buyer,
                'nif' => (string) $nif,
                'address' => (string) $address,
                'cp' => (string) $postcode,
                'city' => (string) $city,
                'province' => '',
                'country' => 'ES',
                'email' => (string) $mail,
            ],
            'course_title' => (string) $course,
            'code_hash' => hash('sha256', (string) $code),
        ];
    }

    private static function money(string $raw): string
    {
        $raw = trim(str_replace(',', '.', $raw));
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw new RuntimeException('GIFT_AMOUNT_INVALID');
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($fraction, 2, '0');
        if ($cents <= 0) throw new RuntimeException('GIFT_AMOUNT_ZERO');
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
