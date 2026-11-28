<?php
declare(strict_types=1);

/** #2022: independent READ boundary; never grants a course or student WRITE. */
final class IntranetCourseConsultationAccess
{
    public const ROUTE = '/curs/mostrar-curs/';
    public const CSRF_SCOPE = 'curs_consulta';

    public static function open(bool $ajax): Usuari
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (!in_array($_SERVER['HTTP_HOST'] ?? null, ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
            || getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_COURSE_CONSULTATION_DEV_ENABLED') !== '1') {
            throw new RuntimeException('Consulta curs encara no disponible', 503);
        }
        if ($ajax) {
            if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
                || ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://intranet-dev.prisma.cat'
                || !in_array(strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')), ['', 'same-origin'], true)) {
                throw new RuntimeException('Origen no permès', 403);
            }
        }
        require __DIR__ . '/inc/comprovarSessio.php';
        if (!($configOk ?? false)) throw new RuntimeException('Sessió no autoritzada', 401);
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        SifAuthenticatedActor::fromUser($user);
        LegacyInvoiceReadAuthorization::assertCanView($user, self::ROUTE);
        return $user;
    }

    /** Enrollment navigation additionally needs the existing student READ ACL. */
    public static function assertStudentRead(Usuari $user): void
    {
        require_once __DIR__ . '/IntranetStudentConsultationAccess.php';
        LegacyInvoiceReadAuthorization::assertCanView($user, IntranetStudentConsultationAccess::ROUTE);
    }
}
