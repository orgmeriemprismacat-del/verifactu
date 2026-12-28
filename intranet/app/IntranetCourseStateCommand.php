<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetCourseStateManager.php';

/** Private HTTP boundary; no public route or factory registered in this PR. */
final class IntranetCourseStateCommand
{
    public const ROUTE='/cursos/previ-inici-cursos/estat-cursos/';
    public const CSRF_SCOPE='course_state';

    public static function checkRequest(array $server): void
    {
        if (($server['REQUEST_METHOD']??'')!=='POST') throw new RuntimeException('Cal POST',405);
        if (!in_array($server['HTTP_HOST']??'', ['intranet-dev.prisma.cat','intranet-dev.prisma.cat:443'],true)
            || ($server['HTTP_ORIGIN']??'')!=='https://intranet-dev.prisma.cat'
            || ($server['HTTP_X_REQUESTED_WITH']??'')!=='XMLHttpRequest'
            || !in_array($server['HTTP_SEC_FETCH_SITE']??'same-origin',['same-origin'],true))
            throw new RuntimeException('Origen no permès',403);
        if (!preg_match('~^application/json(?:\s*;\s*charset=utf-8)?$~iD',(string)($server['CONTENT_TYPE']??'')))
            throw new RuntimeException('Cal JSON',415);
    }

    private static function fields(array $input,array $keys): bool
    { return count($input)===count($keys) && array_diff(array_keys($input),$keys)===[]; }

    public static function parse(string $body): array
    {
        if (strlen($body)>8192) throw new RuntimeException('Petició massa gran',413);
        try {$input=json_decode($body,true,12,JSON_THROW_ON_ERROR);}
        catch (JsonException $e) {throw new RuntimeException('JSON invàlid',422,$e);}
        if (!is_array($input) || !is_array($input['edition']??null) || !is_string($input['action']??null))
            throw new RuntimeException('Ordre invàlida',422);
        $action=$input['action'];
        $keys=match($action) {
            'preview_cancellation'=>['action','edition','from'],
            'confirm','resume_cancellation'=>['action','edition','from','to','reason','request_id','fingerprint','confirmed'],
            default=>throw new RuntimeException('Ordre desconeguda',422)
        };
        if (!self::fields($input,$keys)) throw new RuntimeException('Camps no admesos',422);
        $input['edition']=IntranetCourseStateManager::edition($input['edition']);
        foreach (array_diff($keys,['action','edition','confirmed','fingerprint']) as $field)
            if (!is_string($input[$field])) throw new RuntimeException('Camp invàlid',422);
        if ($action==='confirm' || $action==='resume_cancellation') {
            if ($input['confirmed']!==true) throw new RuntimeException('Cal confirmació explícita',422);
            if ($action==='resume_cancellation' && ($input['to']!=='ANUL·LAT' || $input['fingerprint']!==null))
                throw new RuntimeException('Recuperació només de l’anul·lació original',422);
            IntranetCourseStateManager::transition($input['from'],$input['to']);
            IntranetCourseStateManager::requestId($input['request_id']);
            if ($input['to']==='ANUL·LAT') {
                if ($input['fingerprint']!==null && (!is_string($input['fingerprint']) || !preg_match('/^[a-f0-9]{64}$/D',$input['fingerprint'])))
                    throw new RuntimeException('Fingerprint invàlid',422);
            } elseif ($input['fingerprint']!==null) {
                throw new RuntimeException('Camp no aplicable',422);
            }
        } else {
            IntranetCourseStateManager::transition($input['from'],'ANUL·LAT');
        }
        return $input;
    }

    public static function authorize(array $server): string
    {
        self::checkRequest($server);
        require_once __DIR__.'/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Només DEV',503);
        require __DIR__.'/inc/comprovarSessio.php';
        if (!($configOk??false)) throw new RuntimeException('Sessió no autoritzada',401);
        require_once __DIR__.'/SifAuthenticatedActor.php';
        require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
        require_once __DIR__.'/IntranetMutationCsrf.php';
        $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
        [$actor]=SifAuthenticatedActor::fromUser($user);
        LegacyInvoiceReadAuthorization::assertCanView($user,self::ROUTE);
        IntranetMutationCsrf::assertValid(self::CSRF_SCOPE,$server);
        self::assertCanEdit($user);
        return $actor;
    }

    /** Recovery is a dedicated authenticated developer operation, not a general WRITE permission. */
    public static function isRecoveryActor(string $actor):bool
    {return $actor==='meriem_developer';}

    public static function assertRecoveryActor(string $actor):void
    {
        if (!self::isRecoveryActor($actor)) throw new RuntimeException('CUR010_RECOVERY_DEVELOPER_ONLY',403);
    }

    /** Exact WRITE policy shared by the read-only UI readiness and POST. */
    public static function assertCanEdit(Usuari $user): void
    {
        [$actor]=SifAuthenticatedActor::fromUser($user);
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__.'/IntranetRbacAuthorization.php';
            IntranetRbacAuthorization::withConnection(static function(IntranetRbacAuthorization $acl) use($actor):void {
                $acl->assertUsernameRoute($actor,self::ROUTE,'WRITE');
            });
        } else {
            $db=new ConnexioIntranet();
            $db->connectarBD();
            try {
                $stmt=$db->prepare('SELECT ROLS_EDITAR FROM apartats WHERE URL=? LIMIT 2');
                $route=self::ROUTE;
                if (!$stmt->bind_param('s',$route) || !$stmt->execute() || !$stmt->store_result() || $stmt->num_rows!==1)
                    throw new RuntimeException('Política absent o ambigua',403);
                if (!$stmt->bind_result($roles) || !$stmt->fetch() || !is_string($roles)
                    || trim($roles)==='' || !$user->tePermisVisualitzacio($roles))
                    throw new RuntimeException('Sense WRITE',403);
            } finally {if (isset($db->connexio) && $db->connexio instanceof mysqli) $db->desconectarBD();}
        }
    }

    /** Factory is server-owned; never derive it or a handler name from HTTP. */
    public static function run(array $server,string $body,Closure $factory): array
    {
        $actor=self::authorize($server);
        $p=self::parse($body);
        if ($p['action']==='resume_cancellation') throw new RuntimeException('Recuperació privada no disponible',503);
        $manager=$factory();
        if (!$manager instanceof IntranetCourseStateManager) throw new RuntimeException('Servei no disponible',503);
        return match($p['action']) {
            'preview_cancellation'=>$manager->previewCancellation($actor,$p['edition'],$p['from']),
            'confirm'=>$manager->confirm($actor,$p['edition'],$p['from'],$p['to'],$p['reason'],
                $p['request_id'],$p['fingerprint'])
        };
    }
}
