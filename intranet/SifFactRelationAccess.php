<?php
declare(strict_types=1);

/** UC-044 identity/ACL/CSRF boundary, independent of UC-005 rectification rights. */
final class SifFactRelationAccess
{
    public static function enabled(): bool { return getenv('SIF_UC044_UI_ENABLED')==='1'; }
    public static function resolve(object $user,object $intranet,bool $write=false): array
    {
        if (!method_exists($intranet,'consultaRolsUsuari') || !method_exists($user,'replaceRols')) {
            throw new RuntimeException('UC044_ROLE_REFRESH_UNAVAILABLE',503);
        }
        $user->replaceRols((string)$intranet->consultaRolsUsuari());
        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/factura/');
        if ($write) LegacyInvoiceMutationAuthorization::assertCanEdit($user,$intranet,'/alumnes/factura/');
        [$id,$roles]=SifAuthenticatedActor::fromUser($user);
        $normalized=array_values(array_unique(array_map(static fn($r):string=>strtoupper(trim((string)$r)),$roles)));
        $read=self::roles('SIF_UC044_READ_ROLES');$edit=self::roles('SIF_UC044_WRITE_ROLES');
        if (array_intersect($normalized,$write?$edit:array_merge($read,$edit))===[]) {
            throw new RuntimeException('UC044_ROLE_DENIED',403);
        }
        $canWrite=array_intersect($normalized,$edit)!==[];
        if ($canWrite && !$write) {
            try { LegacyInvoiceMutationAuthorization::assertCanEdit($user,$intranet,'/alumnes/factura/'); }
            catch (Throwable $error) { $canWrite=false; }
        }
        return ['actor_id'=>$id,'roles'=>$normalized,'can_write'=>$canWrite];
    }
    /** Isolate a pending browser command by authenticated actor and PAY target. */
    public static function storageScopeHash(string $actorId): string
    {
        return hash('sha256',implode("\n",[
            $actorId,
            strtolower(trim((string)(getenv('SIF_ENV')?:getenv('PRISMA_ENV')?:'local'))),
            trim((string)(getenv('SIF_UC044_API_URL')?:'')),
        ]));
    }
    public static function token(): string
    {
        if (!isset($_SESSION['uc044_csrf'],$_SESSION['uc044_csrf_at']) || time()-(int)$_SESSION['uc044_csrf_at']>7200) {
            $_SESSION['uc044_csrf']=bin2hex(random_bytes(32));$_SESSION['uc044_csrf_at']=time();
        }
        return (string)$_SESSION['uc044_csrf'];
    }
    public static function assertCsrf(array $server): void
    {
        $expected=$_SESSION['uc044_csrf']??'';$received=$server['HTTP_X_CSRF_TOKEN']??'';
        $created=$_SESSION['uc044_csrf_at']??0;
        if (!is_string($received) || !is_string($expected) || preg_match('/^[a-f0-9]{64}$/D',$expected)!==1
            || !is_int($created) || $created<=0 || time()-$created>7200 || $created>time()
            || !hash_equals($expected,$received)) throw new RuntimeException('UC044_CSRF_DENIED',403);
    }
    public static function client(): SifInternalIncidentClient
    {
        // Reuse the canonical signed transport with its injected path/URL;
        // that client enforces HTTPS, the PAY allowlist and matching environment.
        $url=trim((string)(getenv('SIF_UC044_API_URL')?:''));
        if ($url==='') throw new RuntimeException('UC044_API_UNCONFIGURED',503);
        return new SifInternalIncidentClient($url,'/api/fact-relations/manage.php');
    }
    private static function roles(string $key): array
    {
        return array_values(array_filter(array_map(static fn(string $v):string=>strtoupper(trim($v)),explode(',',getenv($key)?:''))));
    }
}
