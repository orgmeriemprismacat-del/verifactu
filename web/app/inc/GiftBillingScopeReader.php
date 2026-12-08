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

    /** Capture only explicitly declared fiscal metadata. Never infer IDOtro from UC087. */
    public static function buyerFiscalMetadata(string $country, mixed $province, ?array $document, mixed $type): array
    {
        if (!is_string($province) || !is_string($type)
            || preg_match('//u', $province) !== 1 || preg_match('/[\p{C}<>]/u', $province) !== 0
            || preg_match_all('/./us', $province) > 100) {
            throw new InvalidArgumentException('GIFT_BUYER_FISCAL_METADATA_INVALID', 422);
        }
        $province = trim($province);
        if ($country === 'ES' && preg_match('/[^\p{Z}\p{C}]/u', $province) !== 1) {
            throw new InvalidArgumentException('GIFT_BUYER_FISCAL_PROVINCE_REQUIRED', 422);
        }
        $type = strtoupper(trim($type));
        $issuer = $document['country'] ?? null;
        $spanish = $issuer === 'ES' && in_array($document['type'] ?? null, ['DNI','NIE'], true);
        if ($spanish) {
            if (!in_array($type, ['', 'NIF'], true)) {
                throw new InvalidArgumentException('GIFT_BUYER_FISCAL_TYPE_INVALID', 422);
            }
            return ['province' => $province, 'id_type' => 'NIF'];
        }
        // An unclassified buyer may reserve a gift, but cannot use automatic fiscal issuance.
        if ($type === '') return ['province' => $province];
        if (!in_array($type, ['02','03','04','05','06'], true)
            || !is_string($issuer) || $issuer === 'ES' || !preg_match('/^[A-Z]{2}$/D', $issuer)) {
            throw new InvalidArgumentException('GIFT_BUYER_FISCAL_CLASSIFICATION_REQUIRED', 422);
        }
        return ['province' => $province, 'id_type' => $type, 'id_country' => $issuer];
    }

    /** Validate the same fields as PAY before a new eligible reservation is written.
     * An explicitly unclassified or temporarily disabled foreign identifier can
     * still reserve a gift, but must never become an automatic fiscal recipient.
     */
    public static function validateReservationBilling(array $billing, array $metadata): bool
    {
        if (!isset($metadata['id_type'])) return false;
        try {
            CourseBillingConfirmation::normalize(array_replace($billing, $metadata));
            CourseBillingConfirmation::normalizePayer([
                'name'=>$billing['name'], 'document'=>$billing['nif'],
                'source'=>'PAY_CHECKOUT_DECLARED',
            ]);
            return true;
        } catch (RuntimeException $error) {
            if ($error->getMessage() === 'BILLING_IDENTIFICATION_REVIEW_REQUIRED') return false;
            throw new InvalidArgumentException('GIFT_BUYER_FISCAL_VALIDATION_INVALID', 422, $error);
        }
    }

    public static function read(mysqli $db, int $giftId): array
    {
        if ($giftId <= 0) throw new RuntimeException('GIFT_CHECKOUT_ID_INVALID');
        $stmt = $db->prepare(
            'SELECT ID, IMPORT, CODI, NOM_CURS, NOMC, NIFC, MAILC, ADRECAC, POBLEC, CPC, FACT_REL, PAIS_DOMICILI, DADES_FISCALS_COMPRADOR
             FROM regal WHERE ID = ? LIMIT 2'
        );
        if (!$stmt) throw new RuntimeException('GIFT_CHECKOUT_QUERY_UNAVAILABLE');
        try {
            if (!$stmt->bind_param('i', $giftId) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('GIFT_CHECKOUT_QUERY_UNAVAILABLE');
            }
            if ($stmt->num_rows !== 1) throw new RuntimeException('GIFT_NOT_FOUND_OR_DUPLICATED');
            if (!$stmt->bind_result($id, $value, $code, $title, $name, $nif, $email, $address, $city, $cp, $invoice, $country, $metadataJson)
                || $stmt->fetch() !== true) throw new RuntimeException('GIFT_CHECKOUT_QUERY_UNAVAILABLE');
        } finally {
            $stmt->close();
        }
        if ((int) $id !== $giftId || ($invoice !== null && trim((string) $invoice) !== '' && trim((string) $invoice) !== '0') || trim((string) $code) === '') {
            throw new RuntimeException('GIFT_ALREADY_ISSUED_OR_INVALID');
        }
        $metadata = $metadataJson === null ? [] : json_decode($metadataJson, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($metadata)) throw new RuntimeException('GIFT_BUYER_FISCAL_METADATA_INVALID');
        $amount = self::canonicalAmount($value);
        return [
            'gift_scope' => [
                'gift_id' => $giftId,
                'amount' => $amount,
                'code_sha256' => hash('sha256', trim((string) $code)),
            ],
            'amount' => $amount,
            'title' => (string) $title,
            'buyer_fiscal_classified' => $metadataJson !== null && isset($metadata['id_type']),
            'billing' => [
                'name' => (string) $name,
                'nif' => (string) $nif,
                'address' => (string) $address,
                'cp' => (string) $cp,
                'city' => (string) $city,
                'province' => (string) ($metadata['province'] ?? ''),
                'country' => (string) $country,
                ...array_intersect_key($metadata, array_flip(['id_type','id_country'])),
                'email' => (string) $email,
            ],
        ];
    }
}
