<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** The original CONEGUT route distinguishes funding from ordinary affiliation. */
final class UsocSecretaryEnrollmentModel
{
    public const LEGACY_FUNDED_SOURCE = 'Altres: Curs gratüit USOC';

    public static function resolve(array $row): string
    {
        $model = trim((string) ($row['USOC_PAYMENT_MODEL'] ?? ''));
        $entity = strtoupper(trim((string) ($row['ENTITAT'] ?? '')));
        $hasSource = array_key_exists('CONEGUT', $row)
            && ($row['CONEGUT'] === null || is_string($row['CONEGUT']));
        $fundedSource = $hasSource
            && trim((string) $row['CONEGUT']) === self::LEGACY_FUNDED_SOURCE;
        if ($model !== '') {
            if (!in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
                || ($model === 'ENTITY_FINANCING' && $entity !== 'USOC')
                || ($model === 'AFFILIATE_DISCOUNT' && $fundedSource)) {
                throw SifException::conflict('WEB USOC classification has conflicting source evidence');
            }
            return $model;
        }
        if ((int) ($row['TIPUS_DESC'] ?? -1) !== 4 || !$hasSource) {
            throw SifException::conflict('WEB USOC classification needs its original enrollment source');
        }
        if ($fundedSource && in_array($entity, ['', 'USOC'], true)) {
            return 'ENTITY_FINANCING';
        }
        // In the original registration route, every other CONEGUT value was
        // ordinary affiliation. An entity marker without that route is ambiguous.
        if (!$fundedSource && $entity === '') {
            return 'AFFILIATE_DISCOUNT';
        }
        throw SifException::conflict('WEB enrollment has an ambiguous USOC payment model');
    }
}
