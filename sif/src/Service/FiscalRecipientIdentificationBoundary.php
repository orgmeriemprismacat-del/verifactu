<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Aeat\AeatRecipientCountryCatalog;

/**
 * UC-087. Pure mapping of an explicitly classified fiscal identification.
 * The receptor's country is a postal/fiscal domicile, not a document type.
 * A default of ES is agreed for the domicile but MUST NOT invent an ID type.
 */
final class FiscalRecipientIdentificationBoundary
{
    private const OTHER_ID_TYPES = ['02', '03', '04', '05', '06'];

    /** Normalize declared checkout data without inferring type from foreign residence. */
    public static function normalizeForCheckout(array $billing): array
    {
        foreach (['country', 'id_type', 'id_country'] as $key) {
            if (array_key_exists($key, $billing)) {
                if (!is_string($billing[$key])) {
                    throw SifException::validation('Invalid UC087 checkout ' . $key);
                }
                $billing[$key] = strtoupper(trim($billing[$key]));
            }
        }
        // Empty optional form controls convey no classification or country.
        foreach (['id_type', 'id_country'] as $key) {
            if (($billing[$key] ?? null) === '') unset($billing[$key]);
        }
        $type = $billing['id_type'] ?? (($billing['country'] ?? 'ES') === 'ES' ? 'NIF' : null);
        if (is_string($billing['nif'] ?? null)) {
            $billing['nif'] = $type === 'NIF'
                ? strtoupper((string) preg_replace('/[\s.\-]/u', '', $billing['nif']))
                : trim($billing['nif']);
        }
        self::assertReadyToIssue($billing);
        return $billing;
    }

    /** @return array{NIF: string}|array{IDOtro: array{CodigoPais: string, IDType: string, ID: string}} */
    public static function toAeatIdentifier(array $billing): array
    {
        $countryRaw = array_key_exists('country', $billing) ? $billing['country'] : 'ES';
        $country = self::country($countryRaw, 'recipient country');

        $rawType = array_key_exists('id_type', $billing)
            ? $billing['id_type']
            : ($country === 'ES' ? 'NIF' : null);
        if (!is_string($rawType)) {
            throw SifException::validation('UC087 recipient identification type must be confirmed');
        }
        $type = strtoupper(trim($rawType));

        $document = $billing['nif'] ?? null;
        if (!is_string($document) || preg_match('/\S/u', $document) !== 1
            // Invisible format controls (ZWSP, BOM, bidi overrides) can spoof
            // a fiscal identifier without breaking XML; never accept them.
            || preg_match('/\p{Cf}/u', $document) === 1
            || preg_match('/[\x00-\x1F\x7F<>]/', $document) === 1
            // An XML string cannot contain invalid UTF-8, U+FFFE or U+FFFF.
            // Reject before any invoice is frozen, not in the later codec.
            || preg_match('/\A[\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $document) !== 1) {
            throw SifException::validation('Invalid UC087 recipient identification value');
        }
        $document = trim($document);

        if ($type === 'NIF') {
            $nif = strtoupper($document);
            if (preg_match('/^[A-Z0-9]{9}$/D', $nif) !== 1) {
                throw SifException::validation('Recipient identifier is not a supported AEAT NIF');
            }
            if (isset($billing['id_country']) && $billing['id_country'] !== '') {
                throw SifException::validation('AEAT NIF must not include IDOtro country');
            }
            return ['NIF' => $nif];
        }

        if (!in_array($type, self::OTHER_ID_TYPES, true)) {
            throw SifException::validation('Unapproved UC087 AEAT foreign identification type');
        }
        $length = preg_match('//u', $document) === 1
            ? preg_match_all('/./us', $document) : false;
        if ($length === false || $length > 20) {
            throw SifException::validation('Foreign identification exceeds AEAT 20-character maximum');
        }
        $idCountry = self::country($billing['id_country'] ?? null, 'identifier country');
        if ($idCountry === 'ES') {
            throw SifException::validation('Foreign document country cannot be ES with this ID type');
        }

        return ['IDOtro' => [
            'CodigoPais' => $idCountry,
            'IDType' => $type,
            'ID' => $document,
        ]];
    }

    /**
     * IDType=07 is an exceptional Spanish recipient identification, NOT an
     * ordinary checkout choice or a synonym for error 1239. Only the approved
     * server-side UC076 correction policy may call this method.
     *
     * The mathematical NIF check is NOT a check of AEAT census enrolment.
     */
    public static function toAeatNonCensado07Identifier(string $nif): array
    {
        if (preg_match('/^[A-Z0-9]{9}$/D', $nif) !== 1
            || (SpanishNifControlDiagnostic::inspect($nif)['control'] ?? null) !== 'MATCH') {
            throw SifException::validation('IDType 07 requires a canonically valid Spanish NIF');
        }

        return ['IDOtro' => [
            'CodigoPais' => 'ES',
            'IDType' => '07',
            'ID' => $nif,
        ]];
    }

    /**
     * Runtime fail-closed gate. Mapping alone never authorizes fiscal issuance.
     * The flag defaults OFF until classification and AEAT validation are approved.
     */
    public static function assertReadyToIssue(array $billing): void
    {
        $identifier = self::toAeatIdentifier($billing);
        if (isset($identifier['IDOtro'])
            && getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') !== '1') {
            throw SifException::conflict(
                'UC087 foreign identification is awaiting authorized fiscal classification'
            );
        }
    }

    private static function country(mixed $value, string $label): string
    {
        if (!is_string($value)) {
            throw SifException::validation('Invalid UC087 ' . $label);
        }
        $country = strtoupper(trim($value));
        if (preg_match('/^[A-Z]{2}$/D', $country) !== 1 || $country !== $value
            || !AeatRecipientCountryCatalog::allows($country)) {
            throw SifException::validation('Invalid or noncanonical UC087 ' . $label);
        }
        return $country;
    }
}
