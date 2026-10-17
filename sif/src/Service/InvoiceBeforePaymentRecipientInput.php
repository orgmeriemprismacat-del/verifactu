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
        // UC087: an authorized operator may explicitly correct the fiscal
        // identifier for THIS invoice, never the legacy entity record.
        // Preserve IDOtro case/punctuation; only a canonical NIF is accepted
        // without the shared cross-host UC087 classifier installed.
        if (array_key_exists('billing_document', $input)) {
            $document = $input['billing_document'];
            if (!is_string($document)) {
                throw SifException::validation('UC069 invalid declared fiscal document');
            }
            $document = trim($document);
            $length = preg_match('//u', $document) === 1
                ? preg_match_all('/./us', $document) : false;
            if (!is_int($length) || $length < 1 || $length > 20
                || preg_match('/\\S/u', $document) !== 1
                || preg_match('/\\p{Cf}/u', $document) === 1
                || preg_match('/[\\x00-\\x1F\\x7F<>]/', $document) === 1
                || preg_match('/\\A[\\x{20}-\\x{D7FF}\\x{E000}-\\x{FFFD}\\x{10000}-\\x{10FFFF}]+\\z/uD', $document) !== 1) {
                throw SifException::validation('UC069 invalid declared fiscal document');
            }
            $type = $result['billing_id_type']
                ?? (($result['billing_country'] ?? 'ES') === 'ES' ? 'NIF' : null);
            if ($type === 'NIF' && preg_match('/^[A-Z0-9]{9}$/D', $document) !== 1) {
                throw SifException::validation('UC069 invalid declared fiscal NIF');
            }
            $result['billing_document'] = $document;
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
        if (array_key_exists('billing_document_source', $payload['uc004_context'] ?? [])
            && ($payload['uc004_context']['billing_document_source'] ?? null) !== 'OPERATOR_DECLARED') {
            throw SifException::validation('UC087 document override has no operator provenance');
        }
        // UC087 owns the catalog, NIF/IDOtro mapping and OFF-by-default gate.
        // A non-ES domicile must never silently become an ES document.
        if (class_exists(FiscalRecipientIdentificationBoundary::class)) {
            FiscalRecipientIdentificationBoundary::assertReadyToIssue($billing);
        } else {
            if ($country !== 'ES' || $type !== 'NIF'
                || isset($billing['id_country'])
                || array_key_exists('billing_document_source', $payload['uc004_context'] ?? [])) {
                // New operator-declared fiscal documents never use the
                // historical ES NIF compatibility fallback.
                throw SifException::conflict('UC069 recipient identification dependency UC087 is not installed');
            }
            // Preserve legacy ES billing while enforcing AEAT NIF shape even
            // on a deployment that lacks the new canonical classifier.
            $document = $billing['nif'] ?? null;
            if (!is_string($document)
                || preg_match('/^[A-Z0-9]{9}$/D', strtoupper(trim($document))) !== 1) {
                throw SifException::validation('UC069 legacy ES fiscal NIF has invalid AEAT shape');
            }
        }
    }
}
