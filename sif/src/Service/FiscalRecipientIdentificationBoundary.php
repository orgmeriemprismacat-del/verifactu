<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-087: guard for the ONLY recipient identifier representation currently
 * supported by the official AEAT mapper: Destinatarios/IDDestinatario/NIF.
 *
 * The country on the form defaults to ES by an approved functional decision.
 * A declared foreign country is not proof that an arbitrary ID is a Spanish
 * NIF; the existing mapper has no IDOtro / IDType mapping. Do not guess.
 *
 * This is a representability guard, NOT a legal or checksum verification of
 * the Spanish NIF, and not an exclusion of foreign recipients as a product.
 */
final class FiscalRecipientIdentificationBoundary
{
    public static function assertRepresentableAsNif(array $billing): void
    {
        $rawCountry = array_key_exists('country', $billing) ? $billing['country'] : 'ES';
        if (!is_string($rawCountry)) {
            throw SifException::validation('Invalid recipient fiscal country');
        }

        $country = strtoupper(trim($rawCountry));
        if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            throw SifException::validation('Invalid recipient fiscal country');
        }

        if ($country !== 'ES') {
            throw SifException::validation(
                'UC087 foreign recipient identification needs classified AEAT IDOtro before this checkout or invoice'
            );
        }

        $rawNif = $billing['nif'] ?? null;
        if (!is_string($rawNif)
            || preg_match('/^[A-Z0-9]{9}$/D', strtoupper(trim($rawNif))) !== 1) {
            throw SifException::validation(
                'Recipient NIF is not representable by the current AEAT NIF field'
            );
        }
    }
}
