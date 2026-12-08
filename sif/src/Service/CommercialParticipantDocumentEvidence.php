<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\AeatRecipientCountryCatalog;
use Prisma\Sif\Exception\SifException;

/** UC087 participant evidence, not a party key, payer or fiscal identifier. */
final class CommercialParticipantDocumentEvidence
{
    public static function freeze(array $base, array $row, int $sourceId): array
    {
        $hasType = array_key_exists('TIPUS_DOCUMENT', $row);
        $hasCountry = array_key_exists('PAIS_EMISSOR_DOCUMENT', $row);
        $type = $row['TIPUS_DOCUMENT'] ?? null;
        $country = $row['PAIS_EMISSOR_DOCUMENT'] ?? null;
        if ($hasType !== $hasCountry || ($type === null) !== ($country === null)) {
            throw SifException::conflict('Commercial participant document classification is incomplete');
        }
        // Keep the historical snapshot shape. Unknown does not mean ES.
        if ($type === null) {
            return $base;
        }

        $number = $row['DNI'] ?? null;
        $countries = array_merge(array_diff(AeatRecipientCountryCatalog::codes(),
            ['QU','XB','XU','XN','XG']), ['AX','BL','EH','GF','GP','MF','MQ','SJ']);
        if ($sourceId < 1 || !is_string($type) || !is_string($country)
            || !in_array($type, ['DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'], true)
            || !in_array($country, $countries, true) || !is_string($number)
            || strlen($number) < 3 || strlen($number) > 30
            || preg_match('/\A[A-Z0-9][A-Z0-9 .\/-]*[A-Z0-9]\z/D', $number) !== 1) {
            throw SifException::conflict('Commercial participant document is invalid');
        }
        if (in_array($type, ['DNI','NIE'], true)) {
            $pattern = $type === 'DNI' ? '/^[0-9]{8}[A-Z]$/D' : '/^[XYZ][0-9]{7}[A-Z]$/D';
            if ($country !== 'ES' || preg_match($pattern, $number) !== 1) {
                throw SifException::conflict('Commercial participant Spanish document is invalid');
            }
            $digits = $type === 'DNI' ? substr($number, 0, 8)
                : ['X'=>'0','Y'=>'1','Z'=>'2'][$number[0]] . substr($number, 1, 7);
            if ('TRWAGMYFPDXBNJZSQVHLCKE'[((int)$digits)%23] !== $number[8]) {
                throw SifException::conflict('Commercial participant document control is invalid');
            }
        }
        $base['document_identity'] = [
            'type' => $type,
            'country' => $country,
            'verification_sha256' => hash('sha256', 'UC087-COMMERCIAL-PARTICIPANT-V1|'
                . $sourceId . '|' . $type . '|' . $country . '|' . $number),
        ];
        return $base;
    }

    /** Do not retrofit missing evidence onto an existing operation. */
    public static function assertMatches(mixed $storedJson, array $expected): void
    {
        $stored = is_string($storedJson) ? json_decode($storedJson, true) : null;
        if (!is_array($stored) || self::canonical($stored) !== self::canonical($expected)) {
            throw SifException::conflict('Frozen commercial participant document requires reconciliation');
        }
    }

    private static function canonical(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonical($item);
            }
        }
        return $value;
    }
}
