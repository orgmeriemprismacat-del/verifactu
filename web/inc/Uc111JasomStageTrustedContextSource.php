<?php

declare(strict_types=1);

/**
 * An independently approved, server-only person/fiscal authority.
 * Must inspect persisted, individually verified identity and an immutable
 * source price/tax snapshot. No browser, DNI, numeric WEB.USUARI, arbitrary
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
