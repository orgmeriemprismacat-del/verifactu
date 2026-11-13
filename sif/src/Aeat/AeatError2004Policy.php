<?php

declare(strict_types=1);

namespace Prisma\Sif\Aeat;

/**
 * AEAT: Validaciones y errores VERI*FACTU v1.2.2, §4.3.1 (p. 21).
 *
 * The accepted timestamp warning 2004 is expressly exempt from subsanation.
 * It remains ACCEPTED_WITH_ERRORS in the fiscal ledger: only operational
 * review/incident classification changes. Never suppress another warning.
 */
final class AeatError2004Policy
{
    public static function isNonSubsanable(string $status, array $response): bool
    {
        return $status === 'ACCEPTED_WITH_ERRORS'
            && ($response['estado_envio'] ?? null) === 'ParcialmenteCorrecto'
            && ($response['estado_registro'] ?? null) === 'AceptadoConErrores'
            && ($response['error_code'] ?? null) === '2004'
            && ($response['duplicate'] ?? null) === false
            && is_string($response['csv'] ?? null)
            && trim($response['csv']) !== ''
            && !array_key_exists('flow_control_warning', $response);
    }

    /** Never swallow an independent review, duplicate or flow-control reason. */
    public static function requiresReview(string $status, array $response): bool
    {
        if (array_key_exists('requires_review', $response)
            && $response['requires_review'] !== false
        ) {
            return true;
        }
        if (($response['duplicate'] ?? false) !== false) {
            return true;
        }
        return $status !== 'ACCEPTED' && !self::isNonSubsanable($status, $response);
    }
}
