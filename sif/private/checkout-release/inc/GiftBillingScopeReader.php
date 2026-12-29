<?php
declare(strict_types=1);

/** Read original buyer contact/document data and price, never a fiscal recipient. */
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

    /** Contact address only; do not infer postal values or classify a fiscal document. */
    public static function buyerProvince(string $country, mixed $province): string
    {
        if (!is_string($province) || preg_match('//u', $province) !== 1
            || preg_match('/[\p{C}<>]/u', $province) !== 0
            || preg_match_all('/./us', $province) > 100) {
            throw new InvalidArgumentException('GIFT_BUYER_ADDRESS_PROVINCE_INVALID', 422);
        }
        $province = trim($province);
        if ($country === 'ES' && preg_match('/[^\p{Z}\p{C}]/u', $province) !== 1) {
            throw new InvalidArgumentException('GIFT_BUYER_ADDRESS_PROVINCE_REQUIRED', 422);
        }
        return $province;
    }

    /** Documentary eligibility only, not a fiscal classification or authorization. */
    public static function supportsDirectBuyerDocument(?array $document): bool
    {
        return ($document['country'] ?? null) === 'ES'
            && in_array($document['type'] ?? null, ['DNI','NIE'], true);
    }

    public static function read(mysqli|WebReadOnlySession $db, int $giftId): array
    {
        if ($giftId <= 0) throw new RuntimeException('GIFT_CHECKOUT_ID_INVALID');
        $stmt = $db->prepare(
            'SELECT ID, IMPORT, CODI, NOM_CURS, NOMC, NIFC, MAILC, ADRECAC, POBLEC, CPC, FACT_REL, PAIS_DOMICILI, PROVINCIAC, TIPUS_DOCUMENT_COMPRADOR, PAIS_EMISSOR_DOCUMENT_COMPRADOR
             FROM regal WHERE ID = ? LIMIT 2'
        );
        if (!$stmt) throw new RuntimeException('GIFT_CHECKOUT_QUERY_UNAVAILABLE');
        try {
            if (!$stmt->bind_param('i', $giftId) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('GIFT_CHECKOUT_QUERY_UNAVAILABLE');
            }
            if ($stmt->num_rows !== 1) throw new RuntimeException('GIFT_NOT_FOUND_OR_DUPLICATED');
            if (!$stmt->bind_result($id, $value, $code, $title, $name, $nif, $email, $address, $city, $cp, $invoice, $country, $province, $documentType, $issuer)
                || $stmt->fetch() !== true) throw new RuntimeException('GIFT_CHECKOUT_QUERY_UNAVAILABLE');
        } finally {
            $stmt->close();
        }
        if ((int) $id !== $giftId || ($invoice !== null && trim((string) $invoice) !== '' && trim((string) $invoice) !== '0') || trim((string) $code) === '') {
            throw new RuntimeException('GIFT_ALREADY_ISSUED_OR_INVALID');
        }
        // Legacy missing address fields remain missing and are completed only in recovered PAY.
        $document = ['type'=>$documentType, 'country'=>$issuer];
        $amount = self::canonicalAmount($value);
        return [
            'gift_scope' => [
                'gift_id' => $giftId,
                'amount' => $amount,
                'code_sha256' => hash('sha256', trim((string) $code)),
            ],
            'amount' => $amount,
            'title' => (string) $title,
            'buyer_document' => $document,
            'buyer_address_declared' => $country !== null && $country !== '' && $province !== null,
            'billing' => [
                'name' => (string) $name,
                'nif' => (string) $nif,
                'address' => (string) $address,
                'cp' => (string) $cp,
                'city' => (string) $city,
                'province' => (string) $province,
                'country' => (string) $country,
                'email' => (string) $email,
            ],
        ];
    }
}
