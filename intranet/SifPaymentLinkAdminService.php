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
     * Intranet controller must authenticate session, CSRF and same-origin
     * BEFORE calling this method. Read-only debt, never a school transfer.
     */
    public function previewGroupSchoolDebt(
        object $authenticatedUser, string $uuidOperation, int $idpag
    ): array {
        if ($idpag < 1
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',
                $uuidOperation) !== 1) {
            throw new InvalidArgumentException('Invalid group debt preview', 422);
        }
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn ($role): string => strtoupper(trim((string) $role)), $roles
        ))));
        $allowed = array_values(array_filter(array_map('trim', explode(',',
            strtoupper((string) (getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: ''))
        ))));
        if ($allowed === [] || array_intersect($allowed, $normalized) === []
            || in_array('PAYMENT_CHANNEL', $normalized, true)
            || getenv('SIF_GROUP_SCHOOL_DEBT_PREVIEW_ENABLED') !== '1') {
            throw new RuntimeException('No autoritzat a consultar el deute escolar', 403);
        }
        $response = ($this->client ?? new SifInternalApiClient())->previewGroupSchoolDebt(
            $actorId, $normalized, $uuidOperation, $idpag
        );
        $result = $response['result'] ?? null;
        if (($response['ok'] ?? false) !== true
            || (int) ($response['_http_status'] ?? 0) !== 200
            || !is_array($result)
            || (int) ($result['idpag'] ?? 0) !== $idpag
            || ($result['uuid_operation'] ?? null) !== $uuidOperation
            || ($result['state'] ?? null) !== 'READ_ONLY_FISCAL_REVIEW_REQUIRED'
            || ($result['read_only'] ?? null) !== true
            || ($result['can_commit_takeover'] ?? null) !== false
            || ($result['can_start_redsys'] ?? null) !== false
            || ($result['can_issue_invoice'] ?? null) !== false
            || ($result['can_issue_payment_link'] ?? null) !== false) {
            throw new RuntimeException('El SIF no ha confirmat una lectura segura', 409);
        }
        return $result;
    }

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
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn ($role): string => strtoupper(trim((string) $role)), $roles
        ))));
        $allowed = array_values(array_filter(array_map(
            'trim',
            explode(',', strtoupper((string) (
                getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: ''
            )))
        )));
        if ($allowed === [] || array_intersect($allowed, $normalized) === []) {
            throw new RuntimeException('No autoritzat a preparar deutes de baixes', 403);
        }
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
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn ($role): string => strtoupper(trim((string) $role)), $roles
        ))));
        $allowed = array_values(array_filter(array_map(
            'trim', explode(',', strtoupper((string) (
                getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: ''
            )))
        )));
        if ($allowed === [] || array_intersect($allowed, $normalized) === []
            || getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') !== '1'
        ) {
            throw new RuntimeException('No autoritzat a anul·lar el nou enllaç', 403);
        }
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
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($authenticatedUser);
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn ($role): string => strtoupper(trim((string) $role)), $roles
        ))));
        $allowed = array_values(array_filter(array_map(
            'trim',
            explode(',', strtoupper((string) (
                getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: ''
            )))
        )));
        if ($allowed === [] || array_intersect($allowed, $normalized) === []
            || getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') !== '1'
        ) {
            throw new RuntimeException('No autoritzat a publicar enllaços de deute', 403);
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
            throw new RuntimeException('El SIF no ha confirmat l’anul·lació del vincle', 409);
        }
        return $result;
    }
}
