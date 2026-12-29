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
    public function manageGroupSchoolPayer(object $authenticatedUser, array $request): array
    {
        [$actor, $roles] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $roles = array_values(array_unique(array_map(
            static fn ($role): string => strtoupper(trim((string) $role)), $roles
        )));
        $allowed = array_filter(array_map('trim', explode(',', strtoupper((string)
            (getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: '')))));
        if (getenv('SIF_GROUP_SCHOOL_ADMIN_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)
            || $allowed === [] || array_intersect($allowed, $roles) === []
            || in_array('PAYMENT_CHANNEL', $roles, true)) {
            throw new RuntimeException('Gestió del pagador escolar no autoritzada', 403);
        }
        $response = ($this->client ?? new SifInternalApiClient())
            ->manageGroupSchoolPayer($actor, $roles, $request);
        $result = $response['result'] ?? null;
        if (($response['ok'] ?? null) !== true || ($response['_http_status'] ?? null) !== 200
            || !is_array($result) || ($result['uuid_operation'] ?? null) !== ($request['uuid_operation'] ?? null)
            || ($result['idpag'] ?? null) !== ($request['idpag'] ?? null)
            || ($result['can_start_redsys'] ?? null) !== false) {
            throw new RuntimeException('El SIF no ha verificat el resultat escolar', 409);
        }
        if (($request['action'] ?? null) === 'commit' && ($result['status'] ?? null) !== 'COMMITTED') {
            throw new RuntimeException('Assumpció escolar no confirmada pel SIF', 409);
        }
        return $result;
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

    /**
     * Previews or prepares the fiscal case of an ORIGINAL withdrawn course.
     * PREPARED_NOT_PAYABLE is never a TPV payment link.
     */
    public function manageWithdrawnCourseDebt(
        object $authenticatedUser, int $idInsc,
        string $action, ?string $fingerprint = null
    ): array {
        if ($idInsc <= 0 || !in_array($action, ['preview', 'prepare'], true)) {
            throw new InvalidArgumentException('Invalid original withdrawn-course request', 422);
        }
        require_once __DIR__ . '/IntranetPaymentLinkAuthorization.php';
        [$actorId] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = IntranetPaymentLinkAuthorization::signedRolesFor($authenticatedUser);
        $response = ($this->client ?? new SifInternalApiClient())
            ->manageWithdrawnCourseDebt(
                $actorId, $normalized, $idInsc, $action, $fingerprint
            );
        $result = $response['result'] ?? null;
        if (($response['ok'] ?? false) !== true
            || (int) ($response['_http_status'] ?? 0) !== 200
            || !is_array($result)
        ) {
            throw new RuntimeException('El SIF no ha validat el deute del curs original', 409);
        }
        if ($action === 'prepare'
            && (($result['status'] ?? null) !== 'PREPARED_NOT_PAYABLE'
                || ($result['can_start_redsys'] ?? null) !== false)
        ) {
            throw new RuntimeException('Resposta SIF sense garanties de no cobrament', 409);
        }
        return $result;
    }

    /**
     * One-time finance-only publication. The bearer URL is returned ONCE,
     * never logged and never reconstructed from an archived token hash.
     */
    /** A new link can be cancelled by finance, never by the PAY browser. */
    public function cancelWithdrawnCourseDebtLink(
        object $authenticatedUser, int $idInsc, string $uuidAuth
    ): array {
        require_once __DIR__ . '/IntranetPaymentLinkAuthorization.php';
        [$actorId] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = IntranetPaymentLinkAuthorization::signedRolesFor($authenticatedUser);
        $response = ($this->client ?? new SifInternalApiClient())
            ->cancelWithdrawnCourseDebtLink($actorId, $normalized, $idInsc, $uuidAuth);
        $result = $response['result'] ?? null;
        if (($response['ok'] ?? false) !== true
            || (int) ($response['_http_status'] ?? 0) !== 200
            || !is_array($result)
            || ($result['state'] ?? null) !== 'CANCELLED'
        ) {
            throw new RuntimeException(
                'El SIF no ha confirmat l’anul·lació del nou enllaç', 409
            );
        }
        return $result;
    }

    public function publishWithdrawnCourseDebtLink(
        object $authenticatedUser, int $idInsc, string $uuidAuth
    ): array {
        require_once __DIR__ . '/IntranetPaymentLinkAuthorization.php';
        [$actorId] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = IntranetPaymentLinkAuthorization::signedRolesFor($authenticatedUser);
        if (getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') !== '1') {
            throw new RuntimeException('Publicació de deute de baixa no habilitada', 503);
        }
        $response = ($this->client ?? new SifInternalApiClient())
            ->publishWithdrawnCourseDebtLink($actorId, $normalized, $idInsc, $uuidAuth);
        $result = $response['result'] ?? null;
        if (($response['ok'] ?? null) !== true
            || (int) ($response['_http_status'] ?? 0) !== 200
            || !is_array($result) || ($result['state'] ?? null) !== 'LINK_ISSUED'
            || !is_string($result['url'] ?? null)
            || !is_string($result['expires_at'] ?? null)
            || ($result['can_start_redsys'] ?? null) !== false
        ) {
            throw new RuntimeException('El SIF no ha confirmat la nova autorització de pagament', 409);
        }
        return $result;
    }

    /**
     * Read-only identity check for the EXACT enrollment + IDPAG that will be
     * cancelled. No invoice-read feature flag and no economic mutation.
     */
    public function previewOriginalCourseLink(
        object $authenticatedUser, int $idInsc, int $idpag
    ): array {
        if ($idInsc < 1 || $idpag < 1) {
            throw new InvalidArgumentException('Invalid original course payment identity', 422);
        }
        require_once __DIR__ . '/IntranetPaymentLinkAuthorization.php';
        [$actorId] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $roles = $this->client?->hasCourseCancellationContext() ? SifAuthenticatedActor::fromUser($authenticatedUser)[1]
            : IntranetPaymentLinkAuthorization::signedRolesFor($authenticatedUser);
        $result = ($this->client ?? new SifInternalApiClient())
            ->previewOriginalCoursePaymentLink($actorId, $roles, $idInsc, $idpag);
        if (($result['ok'] ?? false) !== true
            || ($result['read_only'] ?? false) !== true
            || ($this->client?->hasIndividualCancellationContext() && (
                ($result['anchor_enrollment_id'] ?? null) !== $idInsc
                || ($result['idpag'] ?? null) !== $idpag
                || !is_bool($result['link_blocked'] ?? null)
            ))
            || (int) ($result['anchor_enrollment_id'] ?? 0) !== $idInsc
            || (int) ($result['idpag'] ?? 0) !== $idpag
            || (int) ($result['_http_status'] ?? 0) !== 200
        ) {
            $http = (int) ($result['_http_status'] ?? 0);
            // The SIF response can be 401/403/503; never log its body or payment IDs.
            error_log('INTRA_PAYMENT_LINK_SIF_PREVIEW_REJECTED http=' . $http
                . ' ok=' . (($result['ok'] ?? false) === true ? '1' : '0'));
            if ($this->client?->hasIndividualCancellationContext() && in_array($http,[401,403],true)) {
                throw new RuntimeException('Consulta de PAY no autoritzada pel SIF', $http);
            }
            throw new RuntimeException(
                'El SIF no ha verificat la identitat del pagament original',
                $http >= 500 ? 503 : 409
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
        require_once __DIR__ . '/IntranetPaymentLinkAuthorization.php';
        [$actorId] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = $this->client?->hasCourseCancellationContext() ? SifAuthenticatedActor::fromUser($authenticatedUser)[1]
            : IntranetPaymentLinkAuthorization::signedRolesFor($authenticatedUser);
        if ($reasonCode === 'PAYER_TRANSFER') {
            throw new RuntimeException(
                'El canvi de pagador a escola requereix operació atòmica de grup', 409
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
            $http = (int) ($result['_http_status'] ?? 0);
            error_log('INTRA_PAYMENT_LINK_SIF_BLOCK_REJECTED http=' . $http
                . ' ok=' . (($result['ok'] ?? false) === true ? '1' : '0'));
            throw new RuntimeException(
                'El SIF no ha confirmat l’anul·lació del vincle',
                $http >= 500 ? 503 : 409
            );
        }
        return $result;
    }
}
