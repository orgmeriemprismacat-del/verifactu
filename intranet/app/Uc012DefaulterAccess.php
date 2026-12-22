<?php
declare(strict_types=1);

require_once __DIR__ . '/ClaimLegacyMutationGuard.php';
require_once __DIR__ . '/Uc002PaymentAccess.php';
require_once __DIR__ . '/SifAuthenticatedActor.php';

/** Fixed FAC-028 URL, current database permissions, no legacy session Intranet object. */
final class Uc012DefaulterAccess
{
    public const ROUTE = '/facturacio/morosos/';

    public static function open(bool $write = false): array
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
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__.'/IntranetRbacAuthorization.php';
            $canWrite=IntranetRbacAuthorization::withConnection(static function (IntranetRbacAuthorization $acl) use($user,$write): bool {
                $name=IntranetRbacAuthorization::username($user);
                $acl->assertUsernameRoute($name,self::ROUTE,'READ');
                if ($write) { $acl->assertUsernameRoute($name,self::ROUTE,'WRITE'); return true; }
                try { $acl->assertUsernameRoute($name,self::ROUTE,'WRITE'); return true; }
                catch (RuntimeException $error) { if ((int)$error->getCode()!==403) throw $error; return false; }
            });
            if ($write) {
                LegacyInvoiceMutationAuthorization::assertSameOrigin();
                IntranetMutationCsrf::assertValid(ClaimLegacyMutationGuard::CSRF_SCOPE,$_SERVER);
            }
            return [$user,$canWrite,...SifAuthenticatedActor::fromUser($user)];
        }
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            $route = self::ROUTE;
            $stmt = $db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
            if (!$stmt->bind_param('s', $route) || !$stmt->execute() || !$stmt->store_result()
                || $stmt->num_rows !== 1 || !$stmt->bind_result($read, $edit) || !$stmt->fetch()) {
                throw new RuntimeException('Permisos de morosos no disponibles', 403);
            }
            Uc002PaymentAccess::assertPermissions($user, $read, $edit, $write);
            $canWrite = is_string($edit) && trim($edit) !== '' && $user->tePermisVisualitzacio($edit);
            if ($write) {
                // Use canonical UC012 guard with the role just read from the exact URL.
                // No session-cached authorization, referer-based route or new role.
                $acl = new class($edit) {
                    public function __construct(private string $edit) {}
                    public function consultaRolsEdiicio(string $url): string {
                        return $url === Uc012DefaulterAccess::ROUTE ? $this->edit : '';
                    }
                };
                ClaimLegacyMutationGuard::assertAllowed($user, $acl, 'DEFAULTER');
            }
            return [$user, $canWrite, ...SifAuthenticatedActor::fromUser($user)];
        } finally { $db->desconectarBD(); }
    }
}
