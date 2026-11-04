<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';
require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';

/**
 * UC-012: reusable, inert server-side guard for legacy debt-claim mutations.
 *
 * The server supplies a fixed stage for each endpoint. Never infer the
 * permission from HTTP_REFERER, a form field, or a client-selected route.
 * This does not restore sessions, mutate debt, send email, or enable cutover.
 */
final class ClaimLegacyMutationGuard
{
    public const CSRF_SCOPE = 'uc012_debt_claim';

    private const PERMISSION_PAGE_BY_STAGE = [
        'FIRST' => '/facturacio/primera-reclamacio/',
        'COURSE_END' => '/facturacio/recordatori-pagament/',
        'FINAL' => '/facturacio/reclamacio-final/',
        'DEFAULTER' => '/facturacio/morosos/',
    ];

    public static function assertAllowed($user, $intranet, string $stage): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            header('Allow: POST');
            throw new RuntimeException('Mètode no permès.', 405);
        }

        // Do not accept alias routes or a user-provided permission name.
        if (!isset(self::PERMISSION_PAGE_BY_STAGE[$stage])) {
            throw new RuntimeException('Fase de reclamació no autoritzada.', 422);
        }

        LegacyInvoiceMutationAuthorization::assertSameOrigin();
        IntranetMutationCsrf::assertValid(self::CSRF_SCOPE, $_SERVER);
        LegacyInvoiceMutationAuthorization::assertCanEdit(
            $user,
            $intranet,
            self::PERMISSION_PAGE_BY_STAGE[$stage]
        );
    }

    public static function positiveInscriptionId(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1) {
            throw new RuntimeException('Inscripció no vàlida.', 422);
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($id === false) {
            throw new RuntimeException('Inscripció no vàlida.', 422);
        }

        return (int) $id;
    }
}
