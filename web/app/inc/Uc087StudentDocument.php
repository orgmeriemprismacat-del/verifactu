<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/**
 * Academic/student identity only. No physical document authenticity review.
 * Not an AEAT recipient classification: invoice identification is confirmed
 * separately on PAY and must remain immutable after issuing.
 */
// PAY may already have loaded the canonical class through its SIF bootstrap.
// The standalone WEB uses the promoted local dependency without redefining it.
if (!class_exists(\Prisma\Sif\Aeat\AeatRecipientCountryCatalog::class)) {
    require_once PrismaWebLayout::path('inc/uc087/AeatRecipientCountryCatalog.php');
}

final class Uc087StudentDocument
{
    public const DNI = 'DNI';
    public const NIE = 'NIE';
    public const PASSPORT = 'PASSAPORT';
    public const FOREIGN_ID = 'DOC_ID_ESTRANGER';
    public const OTHER = 'ALTRE_ACREDITATIU';

    // Real ISO-3166-1 territories omitted by the fiscal AEAT country catalog.
    // Academic issuer capture must not inherit fiscal XML omissions. These
    // codes do not extend AEAT/SIF eligibility or enable IDOtro issuance.
    private const ADDITIONAL_ISSUER_COUNTRIES = ['AX', 'BL', 'EH', 'GF', 'GP', 'MF', 'MQ', 'SJ'];

    /** @return list<string> ISO-3166-1 academic issuers, excluding AEAT pseudo-countries. */
    public static function issuerCountries(): array
    {
        return array_values(array_unique(array_merge(
            array_diff(
                \Prisma\Sif\Aeat\AeatRecipientCountryCatalog::codes(),
                ['QU', 'XB', 'XU', 'XN', 'XG']
            ),
            self::ADDITIONAL_ISSUER_COUNTRIES
        )));
    }

    /** @return array{type:string,country:string,number:string} */
    public static function fromRequest(array $post): array
    {
        $rawType = $post['tipus_document'] ?? null;
        $rawCountry = $post['pais_emissor_document'] ?? null;
        $rawDocument = $post['dni'] ?? null;
        if (!is_string($rawType) || !is_string($rawCountry) || !is_string($rawDocument)) {
            throw new InvalidArgumentException('UC087_DOCUMENT_FIELDS_REQUIRED');
        }
        $type = trim($rawType);
        if (!in_array($type, [self::DNI, self::NIE, self::PASSPORT, self::FOREIGN_ID, self::OTHER], true)) {
            throw new InvalidArgumentException('UC087_DOCUMENT_TYPE_INVALID');
        }
        $country = strtoupper(trim($rawCountry));
        if (!preg_match('/^[A-Z]{2}$/D', $country)
            || !in_array($country, self::issuerCountries(), true)) {
            throw new InvalidArgumentException('UC087_DOCUMENT_COUNTRY_INVALID');
        }
        if (in_array($type, [self::DNI, self::NIE], true) && $country !== 'ES') {
            throw new InvalidArgumentException('UC087_SPANISH_DOCUMENT_COUNTRY_INVALID');
        }

        if (in_array($type, [self::DNI, self::NIE], true)) {
            $number = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($rawDocument)));
            $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';
            if ($type === self::DNI) {
                if (preg_match('/^[0-9]{8}[A-Z]$/D', $number) !== 1
                    || $letters[((int) substr($number, 0, 8)) % 23] !== $number[8]) {
                    throw new InvalidArgumentException('UC087_DNI_CONTROL_INVALID');
                }
            } else {
                if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/D', $number) !== 1) {
                    throw new InvalidArgumentException('UC087_NIE_CONTROL_INVALID');
                }
                $digit = ['X' => '0', 'Y' => '1', 'Z' => '2'][$number[0]];
                if ($letters[((int) ($digit . substr($number, 1, 7))) % 23] !== $number[8]) {
                    throw new InvalidArgumentException('UC087_NIE_CONTROL_INVALID');
                }
            }
        } else {
            // Passports and foreign IDs have no globally verifiable checksum.
            // Do not make a Secretariat review or an authenticity claim.
            // The existing academic WEB writer uses Text::text_maj before
            // storing DNI. Normalize foreign ASCII the same way here, so
            // the validated value, UC107 lock and durable INSERT agree.
            $number = strtoupper(trim($rawDocument));
            $count = preg_match_all('/./us', $number);
            if (!is_int($count) || $count < 3 || $count > 30
                // UC107 academic lock still requires ASCII to avoid non-binary
                // collation ambiguity; this is a format policy, not authenticity.
                || preg_match('/\A[A-Za-z0-9][A-Za-z0-9 .\/-]*[A-Za-z0-9]\z/D', $number) !== 1) {
                throw new InvalidArgumentException('UC087_FOREIGN_DOCUMENT_FORMAT_INVALID');
            }
        }
        return ['type' => $type, 'country' => $country, 'number' => $number];
    }
}
