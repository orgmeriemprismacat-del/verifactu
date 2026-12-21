<?php
declare(strict_types=1);
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/IntranetRuntimeEnvironment.php';
final class IntranetEducationReportsAccess
{
    public const ROUTE='/cursos/ultimes-tasques/fer-informes-educacio/';
    public static function user(bool $checked): Usuari
    {
        if (!$checked || session_status()!==PHP_SESSION_ACTIVE) throw new RuntimeException('EDUCATION_SESSION_REQUIRED',401);
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('EDUCATION_ENV_DENIED',503);
        return SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
    }
    private static function tokens(mixed $raw): array
    {
        if (!is_array($raw)) return [];
        $out=[];
        foreach ($raw as $value) {
            $token=trim((string)$value);
            if ($token==='') continue;
            if (preg_match('/^(0|[1-9][0-9]{0,9})$/D',$token)!==1 || (float)$token>2147483647) return [];
            $out[]=$token;
        }
        return $out;
    }
    public static function authorize(Usuari $user,bool $write=false): void
    {
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__.'/IntranetRbacAuthorization.php';
            IntranetRbacAuthorization::withConnection(static function (IntranetRbacAuthorization $acl) use($user,$write): void {
                $name=IntranetRbacAuthorization::username($user);
                $acl->assertUsernameRoute($name,self::ROUTE,'READ');
                if ($write) $acl->assertUsernameRoute($name,self::ROUTE,'WRITE');
            });
            return;
        }
        $db=new ConnexioIntranet();
        try {
            $db->connectarBD();
            $q=$db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY ? LIMIT 2');
            $route=self::ROUTE;
            $q->bind_param('s',$route);
            $q->execute(); $q->store_result();
            if ($q->num_rows!==1) throw new RuntimeException('EDUCATION_ACL_MISSING',403);
            $q->bind_result($read,$edit);
            if (!$q->fetch()) throw new RuntimeException('EDUCATION_ACL_MISSING',403);
            $roles=self::tokens($user->getRols());
            if (array_intersect($roles,self::tokens(explode('|',(string)$read)))===[]
                || ($write && array_intersect($roles,self::tokens(explode('|',(string)$edit)))===[])) {
                throw new RuntimeException('EDUCATION_ACL_DENIED',403);
            }
        } finally { $db->desconectarBD(); }
    }
    public static function enabled(): bool { return getenv('INTRA_EDUCATION_REPORTS_WRITE_ENABLED')==='1'; }
    public static function csrf(): string
    {
        if (!is_string($_SESSION['education_reports_csrf']??null)) $_SESSION['education_reports_csrf']=bin2hex(random_bytes(32));
        return $_SESSION['education_reports_csrf'];
    }
    public static function assertMutation(): void
    {
        if (!self::enabled()) throw new RuntimeException('EDUCATION_WRITE_DISABLED',503);
        if (($_SERVER['HTTP_ORIGIN']??'')!=='https://intranet-dev.prisma.cat'
            || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH']??''))!=='xmlhttprequest'
            || !is_string($_SERVER['HTTP_X_CSRF_TOKEN']??null)
            || !hash_equals(self::csrf(),$_SERVER['HTTP_X_CSRF_TOKEN'])) throw new RuntimeException('EDUCATION_CSRF_DENIED',403);
    }
}
