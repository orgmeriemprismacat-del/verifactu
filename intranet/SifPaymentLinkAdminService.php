<?php

declare(strict_types=1);

require_once __DIR__ . '/SifAuthenticatedActor.php';
require_once __DIR__ . '/SifInternalApiClient.php';

/**
 * Application service for use from an EXISTING authenticated Intranet controller.
 *
 * A controller must check the session, same-origin POST and CSRF BEFORE
 * calling this service. No new public AJAX entry point is created here.
 * The SIF independently checks the signed actor and configured write roles.
 */
final class SifPaymentLinkAdminService
{
    public function __construct(private ?SifInternalApiClient $client = null)
    {
    }

    /**
     * Read-only, original-enrollment economics including any historic
     * rectifications/refunds. The summary is NOT a charge authorization.
     */
    public function viewOriginalCourseEconomics(object $authenticatedUser, int $idInsc): array
    {
        if ($idInsc <= 0) {
            throw new InvalidArgumentException('Invalid original enrollment id', 422);
        }
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($authenticatedUser);
        if ($reasonCode === 'PAYER_TRANSFER') {
            throw new RuntimeException(
                'El canvi de pagador a escola requereix operació atòmica de grup', 409
            );
        }

        $result = ($this->client ?? new SifInternalApiClient())
            ->viewStudentEconomics($actorId, $roles, $idInsc);
        if (($result['ok'] ?? false) !== true
            || ($result['read_only'] ?? false) !== true
            || (int) ($result['person']['anchor_enrollment_id'] ?? 0) !== $idInsc
        ) {
            throw new RuntimeException(
                'Original course economics were not verified by SIF', 409
            );
        }
        return $result;
    }

    public function blockOriginalCourseLink(
        object $authenticatedUser,
        int $idInsc,
        int $idpag,
        string $reasonCode,
        string $sourceType = 'CURS'
    ): array {
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn ($role): string => strtoupper(trim((string) $role)),
            $roles
        ))));
        $allowed = array_values(array_filter(array_map(
            'trim',
            explode(',', strtoupper((string) (
                getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: ''
            )))
        )));
        if ($allowed === [] || array_intersect($allowed, $normalized) === []) {
            throw new RuntimeException(
                'No autoritzat a anul·lar enllaços de cobrament', 403
            );
        }
        if (!in_array($reasonCode, [
            'WITHDRAWAL', 'COURSE_CHANGE', 'PAYER_TRANSFER', 'ADMIN_INVALIDATION',
        ], true)) {
            throw new InvalidArgumentException('Motiu de bloqueig no admès', 422);
        }

        $result = ($this->client ?? new SifInternalApiClient())
            ->blockOriginalCoursePaymentLink(
                $actorId, $normalized, $idInsc, $idpag, $reasonCode, $sourceType
            );
        if (($result['ok'] ?? false) !== true
            || ($result['blocked'] ?? false) !== true
            || (int) ($result['_http_status'] ?? 0) !== 200
        ) {
            throw new RuntimeException('El SIF no ha confirmat l’anul·lació del vincle', 409);
        }
        return $result;
    }
}
