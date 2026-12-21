<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Restrict new UC028 registrations; never manufacture a charge or relax evidence. */
final class RefundRegistrationTransitionalScope
{
    public static function assertPlan(array $evidence, array $plan): void
    {
        if (!in_array($evidence['method'] ?? null, ['REDSYS', 'TRANSFERENCIA'], true)) {
            throw SifException::conflict('Transitional refund requires a verified Redsys or bank transfer receipt');
        }
        foreach ($plan['parts'] as $part) {
            if (($part['uuid_credit'] ?? null) !== null || array_key_exists('credit_ownership_bindings', $part)) {
                throw SifException::conflict('Transitional refund cannot consume monetary credit; review the original case');
            }
        }
    }

    public static function assertSources(array $sources): void
    {
        if (!empty($sources['credits']) || !empty($sources['credit_ownership_bindings'])) {
            throw SifException::conflict('Transitional refund cannot use monetary credit');
        }
        foreach ($sources['lineage'] ?? [] as $source) {
            $lineage = $source['lineage'] ?? null;
            if (!is_array($lineage) || !array_key_exists('credits', $lineage) || !is_array($lineage['movements'] ?? null)) {
                throw SifException::conflict('Transitional refund lineage requires review');
            }
            if ($lineage['credits'] !== []) {
                throw SifException::conflict('Transitional refund cannot use an intermediate monetary credit');
            }
            foreach ($lineage['movements'] as $movement) {
                if (($movement['MOVEMENT_TYPE'] ?? null) === 'COMPENSATION_ALLOCATION' || ($movement['UUID_CREDIT'] ?? null) !== null) {
                    throw SifException::conflict('Transitional refund cannot use compensation funds');
                }
            }
        }
    }
}
