<?php
declare(strict_types=1);

/** Stage qualification for the existing administrative exception only.
 * Never a route/ACL gate, a fiscal permission, or a DEV setting fallback. */
final class IntranetStudentAdminEnvironment
{
    public static function promotionEnabled(?callable $read=null): bool
    {
        $read??='getenv';
        $suffix=match($read('SIF_ENV')){
            'preproduction'=>'PRE','production'=>'PROD',default=>null,
        };
        return $suffix!==null
            && $read('INTRA_CONSULTA_INFO_EDIT_'.$suffix.'_ENABLED')==='1'
            && $read('SIF_INTRANET_PREPARED_IDENTITY_ENABLED')==='1'
            && $read('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
            && $read('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1'
            && $read('SIF_AEAT_ENABLED')==='0' && $read('SIF_FISCAL_QR_ENABLED')==='0';
    }

    public static function enabled(string $scope,?callable $read=null): bool
    {
        $read??='getenv';
        if (!in_array($scope,['general','enrollment','payment'],true)) return false;
        if ($read('SIF_ENV')==='development') return match($scope){
            'general','enrollment'=>$read('INTRA_CONSULTA_INFO_EDIT_DEV')==='1',
            'payment'=>$read('INTRA_PAYMENT_AUDIT_DEV')==='1'||$read('INTRA_COURSE_TERMS_DEV')==='1',
        };
        return self::promotionEnabled($read);
    }

    public static function journalAllowed(): bool
    {
        return getenv('SIF_ENV')==='development'||self::promotionEnabled();
    }

    /** The existing, pinned identity configuration is the only promoted
     * account source. Do not retry on a different profile or environment. */
    private static function preparedSettings(): array
    {
        if (!self::promotionEnabled()) throw new RuntimeException('Editor administratiu fora d’entorn',503);
        require_once __DIR__.'/IntranetIdentityEnvironment.php';
        $web=IntranetIdentityEnvironment::configuration('SIF_LEGACY_DB');
        $intra=IntranetIdentityEnvironment::configuration('SIF_LEGACY_INTRANET_DB');
        if (strcasecmp($web['user'],$intra['user'])===0 || hash_equals($web['password'],$intra['password']))
            throw new RuntimeException('WEB i INTRA no són independents',503);
        foreach (['SIF_DB','SIF_LEGACY_HISTORY_DB','GESTIO_ADMIN_DB','WEB_DB'] as $prefix) {
            $user=getenv($prefix.'_USER');$password=getenv($prefix.'_PASSWORD');
            if ((is_string($user)&&$user!==''&&strcasecmp($intra['user'],$user)===0)
                ||(is_string($password)&&$password!==''&&hash_equals($intra['password'],$password)))
                throw new RuntimeException('Auditoria no independent',503);
        }
        // Where the parallel legacy WEB bundle is configured, it may not
        // designate another account or endpoint. No private-file fallback.
        self::assertLegacyAgreement($web,'getenv');
        return [$web,$intra];
    }

    public static function assertLegacyAgreement(array $web,callable $read): void
    {
        foreach (['HOST'=>'host','NAME'=>'database','PORT'=>'port','USER'=>'user','PASSWORD'=>'password'] as $setting=>$key) {
            $value=$read('INTRA_LEGACY_WEB_DB_'.$setting);
            if ($value!==false && (!is_string($value)||!hash_equals((string)$web[$key],$value)))
                throw new RuntimeException('Perfil WEB no coincideix amb la connexió preparada',503);
        }
    }

    public static function webSchema(): string
    {
        return getenv('SIF_ENV')==='development'?'web_dev':self::preparedSettings()[0]['database'];
    }

    public static function journalSchema(): string
    {
        return getenv('SIF_ENV')==='development'?'intra_dev':self::preparedSettings()[1]['database'];
    }

    public static function preparedWebWriter(): array
    {
        [$web]=self::preparedSettings();
        return ['host'=>$web['host'],'name'=>$web['database'],'port'=>$web['port'],
            'user'=>$web['user'],'password'=>$web['password']];
    }
}
