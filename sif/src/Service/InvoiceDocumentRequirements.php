<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Shared issuance/render contract; missing data must never be invented. */
final class InvoiceDocumentRequirements
{
    public static function recipientErrors(string $type, array $billing): array
    {
        if (in_array(strtoupper(trim($type)), ['F2', 'R5'], true)) {
            return [];
        }
        $errors = [];
        foreach (['name', 'address', 'cp', 'city', 'country'] as $field) {
            if (!is_string($billing[$field] ?? null) || trim($billing[$field]) === '') {
                $errors[] = 'billing.' . $field;
            }
        }
        return $errors;
    }

    public static function issuerErrors(array $issuer): array
    {
        $errors = [];
        foreach (['name', 'nif', 'address', 'postal_code', 'city', 'country'] as $field) {
            $value = $issuer[$field] ?? null;
            if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > 250) {
                $errors[] = 'issuer.' . $field;
            }
        }
        if (isset($issuer['province'])
            && (!is_string($issuer['province']) || strlen(trim($issuer['province'])) > 250)) {
            $errors[] = 'issuer.province';
        }
        return $errors;
    }
}
