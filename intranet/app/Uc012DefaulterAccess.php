<?php
declare(strict_types=1);

require_once __DIR__ . '/ClaimLegacyMutationGuard.php';
require_once __DIR__ . '/Uc002PaymentAccess.php';
require_once __DIR__ . '/SifAuthenticatedActor.php';

/** UC012 DEV session and URL permissions; FAC028 and FAC027 share the
 * current database-backed check, never a serialized legacy Intranet object. */
final class Uc012DefaulterAccess
{
    public const ROUTE = '/facturacio/morosos/';
    public const FINAL_ROUTE = '/facturacio/reclamacio-final/';
    private const CANCELLATION_ROUTE = '/alumnes/mostrar-alumne/';

    public static function open(bool $write = false): array
    {
        return self::openRoute(self::ROUTE, 'DEFAULTER', $write);
    }

    /** Fixed server-side FAC027 entry. No stage or URL from the browser. */
    public static function openFinal(bool $write = false): array
    {
        return self::openRoute(self::FINAL_ROUTE, 'FINAL', $write);
    }

    /** Only after openFinal(true), when the same operator invokes UC006. */
    public static function assertFinalCancellationAccess(object $user): void
    {
        self::routePermissions($user,self::CANCELLATION_ROUTE,true);
    }

    /** A persisted FINAL origin on the UC006 modal requires both URL ACLs.
     * The modal already owns its own POST/origin/CSRF checks. */
    public static function assertBoundFinalAccess(object $user): void
    {
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')!=='1')
            throw new RuntimeException('Reclamació final no disponible',503);
        self::routePermissions($user,self::FINAL_ROUTE,true);
        self::assertFinalCancellationAccess($user);
    }

    /** Historical payment recovery remains on the existing FAC028 screen. */
    public static function canViewDefaulters(object $user): bool
    {
        try { self::routePermissions($user,self::ROUTE,false); return true; }
        catch (RuntimeException $error) { if ((int)$error->getCode()!==403) throw $error; return false; }
    }

    private static function openRoute(string $route,string $stage,bool $write): array
    {
        require_once __DIR__ . '/ConnexioIntranet.php';
        $configOk = false;
        $buffer = ob_get_level();
        ob_start();
        try { require __DIR__ . '/inc/comprovarSessio.php'; }
        finally { while (ob_get_level() > $buffer) ob_end_clean(); }
        if ($configOk !== true || session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Sessió no autoritzada', 401);
        }
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Ruta UC012 exclusiva DEV',503);
        $seen=$_SESSION['dev_seen_at']??null;
        if (!is_int($seen)||$seen>time()||time()-$seen>1800) throw new RuntimeException('Sessió DEV caducada',401);
        [$canWrite,$edit]=self::routePermissions($user,$route,$write);
        if ($write) {
            if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST')
                throw new RuntimeException('Mètode no permès',405);
            if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
                LegacyInvoiceMutationAuthorization::assertSameOrigin();
                IntranetMutationCsrf::assertValid(ClaimLegacyMutationGuard::CSRF_SCOPE,$_SERVER);
            } else {
                // Canonical UC012 guard consumes the exact current ACL row.
                $acl = new class($route,$edit) {
                    public function __construct(private string $route,private string $edit) {}
                    public function consultaRolsEdiicio(string $url): string {
                        return $url === $this->route ? $this->edit : '';
                    }
                };
                if ($stage==='FINAL') ClaimLegacyMutationGuard::assertAllowed($user, $acl, 'FINAL');
                else ClaimLegacyMutationGuard::assertAllowed($user, $acl, 'DEFAULTER');
            }
        }
        return [$user,$canWrite,...SifAuthenticatedActor::fromUser($user)];
    }

    /** The only callers above supply one of the three exact internal routes.
     * READ and WRITE remain separately checked in either RBAC mode. */
    private static function routePermissions(object $user,string $route,bool $write): array
    {
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__.'/IntranetRbacAuthorization.php';
            $canWrite=IntranetRbacAuthorization::withConnection(static function (IntranetRbacAuthorization $acl) use($user,$route,$write): bool {
                $name=IntranetRbacAuthorization::username($user);
                $acl->assertUsernameRoute($name,$route,'READ');
                if ($write) { $acl->assertUsernameRoute($name,$route,'WRITE'); return true; }
                try { $acl->assertUsernameRoute($name,$route,'WRITE'); return true; }
                catch (RuntimeException $error) { if ((int)$error->getCode()!==403) throw $error; return false; }
            });
            return [$canWrite,null];
        }
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            $stmt = $db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
            if (!$stmt->bind_param('s', $route) || !$stmt->execute() || !$stmt->store_result()
                || $stmt->num_rows !== 1 || !$stmt->bind_result($read, $edit) || !$stmt->fetch()) {
                throw new RuntimeException('Permisos UC012 no disponibles', 403);
            }
            Uc002PaymentAccess::assertPermissions($user, $read, $edit, $write);
            return [is_string($edit) && trim($edit) !== '' && $user->tePermisVisualitzacio($edit),$edit];
        } finally { $db->desconectarBD(); }
    }
}
