<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetRuntimeEnvironment.php';
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/IntranetPaymentLinkAuthorization.php';

/** Candidate DEV-only page. No implicit grant from invoice or WEB roles. */
final class IntranetGiftCardAccess
{
    public const ROUTE='/regals-gestio.php';
    private const CSRF='csrf_gift_card_recovery';

    public static function open(): Usuari
    {
        $root=dirname(__DIR__);
        if (!@chdir($root) || !IntranetRuntimeEnvironment::load()
            || getenv('SIF_ENV')!=='development'
            || getenv('INTRA_GIFT_CARD_RECOVERY_ENABLED')!=='1'
            || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            throw new RuntimeException('Gestió de regals no habilitada',503);
        }
        $configOk=false;
        $level=ob_get_level();
        ob_start();
        try { require $root.'/app/inc/comprovarSessio.php'; }
        finally { while(ob_get_level()>$level) ob_end_clean(); }
        $last=$_SESSION['dev_seen_at']??null;
        if (!$configOk || session_status()!==PHP_SESSION_ACTIVE
            || !is_int($last) || $last>time() || time()-$last>1800) {
            throw new RuntimeException('Sessió no autoritzada',401);
        }
        $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
        self::assertAccess($user,false);
        $_SESSION['dev_seen_at']=time();
        return $user;
    }

    /** Re-read exact route ACL; a missing/duplicate apartats row grants nothing. */
    public static function assertAccess(Usuari $user,bool $resend): void
    {
        self::authorizedRoles($user,$resend);
    }

    /** Bind signed numeric roles to the same current route ACL. */
    private static function authorizedRoles(Usuari $user,bool $resend): array
    {
        require_once __DIR__.'/ConnexioIntranet.php';
        $db=new ConnexioIntranet();
        try {
            $db->connectarBD();
            $q=$db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
            $route=self::ROUTE;
            $q->bind_param('s',$route);
            $q->execute();
            $q->store_result();
            if ($q->num_rows!==1) throw new RuntimeException('Apartat REGAL no autoritzat',403);
            $q->bind_result($view,$edit);
            if (!$q->fetch() || !self::canAccess($user->getRols(),(string)$view,(string)$edit,$resend)) {
                throw new RuntimeException('Permís REGAL no autoritzat',403);
            }
            return self::actionRoles($user->getRols(),(string)$view,(string)$edit,$resend);
        } finally {
            try { $db->closeStmt(); } catch (Throwable) {}
            $db->desconectarBD();
        }
    }

    public static function canAccess(array $roles,string $view,string $edit,bool $resend): bool
    {
        return IntranetPaymentLinkAuthorization::canWrite($roles,$view,$resend?$edit:$view);
    }

    public static function actionRoles(array $roles,string $view,string $edit,bool $resend): array
    {
        if (!self::canAccess($roles,$view,$edit,$resend)) return [];
        $allowed=array_map('trim',explode('|',$resend?$edit:$view));
        $matched=[];
        foreach ($roles as $role) {
            $role=(string)$role;
            if (preg_match('/^[1-9][0-9]{0,9}$/D',$role)===1 && in_array($role,$allowed,true)) $matched[$role]=$role;
        }
        return array_values($matched);
    }

    public static function signedActor(Usuari $user,bool $resend): array
    {
        $granted=self::authorizedRoles($user,$resend);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        // Do not let an unrelated user's role satisfy the SIF allowlist.
        $roles=array_values(array_intersect(array_map('strval',$roles),$granted));
        if ($roles===[]) throw new RuntimeException('Permís REGAL no autoritzat',403);
        $roles[]='INTRANET_GIFT_CARD_READ_GRANTED';
        if($resend) $roles[]='INTRANET_GIFT_CARD_RESEND_GRANTED';
        return [$actor,$roles];
    }

    public static function csrf(): string
    {
        $token=$_SESSION[self::CSRF]??null;
        if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)) {
            $token=bin2hex(random_bytes(32));
            $_SESSION[self::CSRF]=$token;
        }
        return $token;
    }

    public static function assertPost(): void
    {
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        $expected=$_SESSION[self::CSRF]??null;
        $received=$_SERVER['HTTP_X_CSRF_TOKEN']??null;
        if (!is_string($expected)||!is_string($received)||!preg_match('/^[a-f0-9]{64}$/D',$expected)
            || !hash_equals($expected,$received)) throw new RuntimeException('CSRF invàlid',403);
    }
}
