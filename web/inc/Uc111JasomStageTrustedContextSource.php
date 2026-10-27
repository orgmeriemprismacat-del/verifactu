<?php

declare(strict_types=1);

/**
 * An independently approved, server-only person/fiscal authority.
 * Must inspect an approved persisted identity source and an immutable
 * source price/tax snapshot. DEC-UC111-IDENTITAT-DOCUMENT-COMPLET approves
 * Uc111JasomEnrollmentPersonSource for the full persisted DNI/NIE, using the
 * existing SIF participant key; this does NOT supply the fiscal half.
 * No browser identity, reconstructed DNI from numeric WEB.USUARI, arbitrary
 * Moodle ID, event hash, live tariff guessing or operator-supplied amount.
 *
 * There is intentionally NO permissive default implementation. A caller must
 * add the approved data resolver when that identity/price source exists.
 */
interface Uc111JasomStageTrustedContextSource
{
    /**
     * @return array<string,mixed> See Uc111JasomStageTrustedContext::validate().
     */
    public function resolve(mysqli $webDb, int $enrollmentId, int $idpag, string $eventFingerprint): array;
}
