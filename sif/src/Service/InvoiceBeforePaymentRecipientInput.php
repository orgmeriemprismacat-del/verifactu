<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Signed operator input only. Postal country does not classify a document. */
final class InvoiceBeforePaymentRecipientInput
{
    public static function normalize(array $input): array
    {
        $result = [];
        foreach (['billing_country', 'billing_id_type', 'billing_id_country'] as $field) {
            if (!array_key_exists($field, $input)) continue;
            if (!is_string($input[$field])) throw SifException::validation('UC069 invalid ' . $field);
            $value = strtoupper(trim($input[$field]));
            $valid = $field === 'billing_id_type'
                ? in_array($value, ['NIF', '02', '03', '04', '05', '06'], true)
                : preg_match('/^[A-Z]{2}$/D', $value) === 1;
            if (!$valid) throw SifException::validation('UC069 invalid ' . $field);
            $result[$field] = $value;
        }
        return $result;
    }

    public static function assertConfirmed(array $payload): void
    {
        if (($payload['uc004_context']['billing_country_source'] ?? null) !== 'OPERATOR_DECLARED') {
            throw SifException::validation('UC069 billing country must be explicitly confirmed');
        }
        $billing = $payload['billing'];
        $country = $billing['country'] ?? '';
        $type = $billing['id_type'] ?? ($country === 'ES' ? 'NIF' : null);
        if ($type !== null && ($payload['uc004_context']['billing_id_type_source'] ?? null) !== 'OPERATOR_DECLARED'
            && !($country === 'ES' && !array_key_exists('id_type', $billing))) {
            throw SifException::validation('UC069 document type must be explicitly declared');
        }
        if (isset($billing['id_country'])
            && ($payload['uc004_context']['billing_id_country_source'] ?? null) !== 'OPERATOR_DECLARED') {
            throw SifException::validation('UC069 document country must be explicitly declared');
        }
        // UC087 owns the catalog, NIF/IDOtro mapping and OFF-by-default gate.
        // A non-ES domicile must never silently become an ES document.
        if (class_exists(FiscalRecipientIdentificationBoundary::class)) {
            FiscalRecipientIdentificationBoundary::assertReadyToIssue($billing);
        } elseif ($country !== 'ES' || $type !== 'NIF' || isset($billing['id_country'])) {
            throw SifException::conflict('UC069 recipient identification dependency UC087 is not installed');
        }
    }
}
