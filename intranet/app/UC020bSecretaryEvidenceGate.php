<?php

declare(strict_types=1);

/**
 * UC-020b INTRANET authority for documentary cases, independent from USOC.
 * SIF rechecks a separate revocable per-case grant on EVERY signed action.
 * No role grants exist by default; never accepts actor/roles/subject from POST.
 */
final class UC020bSecretaryEvidenceGate
{
    private const ACTIONS = [
        'preview'=>'READ_EVIDENCE',
        'download'=>'READ_EVIDENCE',
        'submit'=>'SUBMIT_EVIDENCE',
        'resolve'=>'DECIDE_DISCOUNT',
        'request-case'=>'REQUEST_SENSITIVE_DISCOUNT',
    ];

    public static function assertEnabled(): void
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_UC020B_SECRETARIA_DEV_ENABLED') !== '1') {
            throw new RuntimeException('UC020b secretary evidence route is not enabled.',503);
        }
    }

    public static function action(mixed $action): string
    {
        if (!is_string($action) || !array_key_exists($action,self::ACTIONS)) {
            throw new RuntimeException('Unsupported UC020b evidence action.',422);
        }
        return $action;
    }

    public static function csrf(mixed $expected, mixed $supplied): void
    {
        if (!is_string($expected) || !is_string($supplied)
            || preg_match('/^[a-f0-9]{64}$/D',$expected)!==1
            || !hash_equals($expected,$supplied)) {
            throw new RuntimeException('UC020b session confirmation is missing.',403);
        }
    }

    /**
     * Must be called AFTER inc/comprovarSessio.php rechecked credentials and
     * obtained current roles from INTRANET DB rather than from serialized data.
     */
    public static function actor(bool $configOk,string $action):array
    {
        $action=self::action($action);
        if (!$configOk || session_status()!==PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari']??null)
            || strlen($_SESSION['usuari'])>65536) {
            throw new RuntimeException('UC020b secretary session is not verified.',401);
        }
        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user=@unserialize($_SESSION['usuari'],[
            'allowed_classes'=>[Usuari::class,Text::class],'max_depth'=>64,
        ]);
        [$actor,$currentRoles]=SifAuthenticatedActor::fromUser($user);
        $configured=json_decode((string)(getenv('SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON')?:'{}'),true,16);
        if(!is_array($configured) || array_diff(array_keys($configured),array_keys(self::ACTIONS))!==[]) {
            throw new RuntimeException('UC020b action roles are not configured.',503);
        }
        foreach($configured as $roles) {
            if(!is_array($roles))throw new RuntimeException('UC020b action roles are invalid.',503);
            foreach($roles as $role) {
                if(!is_string($role)||preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1) {
                    throw new RuntimeException('UC020b action roles are invalid.',503);
                }
            }
        }
        $required=$configured[$action]??[];
        if(!is_array($required)||$required===[]) {
            throw new RuntimeException('UC020b action has no approved role configuration.',503);
        }
        $roles=array_map(static fn($x)=>strtoupper(trim((string)$x)),$currentRoles);
        if(array_intersect($required,$roles)===[]) {
            throw new RuntimeException('UC020b secretary lacks documentary rights.',403);
        }
        return [$actor,$currentRoles];
    }

    /**
     * Authorize opening the shared DEV screen for either case intake or
     * evidence review. This is NOT a per-case grant. Individual POST actions
     * independently verify their exact role and SIF scope.
     */
    public static function pageActor(bool $configOk): array
    {
        $unconfigured = false;
        foreach (['request-case', 'preview'] as $action) {
            try {
                return self::actor($configOk, $action);
            } catch (RuntimeException $error) {
                if (!in_array($error->getCode(), [403, 503], true)) {
                    throw $error;
                }
                $unconfigured = $unconfigured || $error->getCode() === 503;
            }
        }
        throw new RuntimeException(
            'UC020b screen requires an explicitly authorized current role.',
            $unconfigured ? 503 : 403
        );
    }

    /** Strict whitelist: no price, category, actor, operation or sensitive reason. */
    public static function payload(array $post):array
    {
        $action=self::action($post['action']??null);
        if($action==='request-case')throw new RuntimeException('Use the dedicated UC020b intake endpoint.',422);
        $keys=array_keys($post);sort($keys);
        $allowed=['action','csrfToken','uuid_validation'];
        if($action==='submit')array_push($allowed,'content_base64','request_id');
        if($action==='resolve')array_push($allowed,'decision','content_hash','request_id');
        sort($allowed);
        if($keys!==$allowed)throw new RuntimeException('UC020b evidence request has extra or missing fields.',422);
        $uuid=$post['uuid_validation'];
        if(!is_string($uuid) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$uuid)!==1) {
            throw new RuntimeException('UC020b validation UUID malformed.',422);
        }
        $payload=['action'=>$action,'uuid_validation'=>strtolower($uuid)];
        if($action==='preview'||$action==='download')return $payload;
        $requestId=$post['request_id'];
        if(!is_string($requestId)||preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$requestId)!==1) {
            throw new RuntimeException('UC020b stable business request id required.',422);
        }
        $payload['request_id']=$requestId;
        if($action==='resolve') {
            if(!in_array($post['decision'],['APPROVED','REJECTED'],true)
                || !is_string($post['content_hash'])
                || preg_match('/^[a-f0-9]{64}$/D',$post['content_hash'])!==1) {
                throw new RuntimeException('UC020b manual decision/hash malformed.',422);
            }
            $payload['decision']=$post['decision'];
            $payload['content_hash']=$post['content_hash'];
        }else {
            $encoded=$post['content_base64'];
            if(!is_string($encoded)||$encoded===''||strlen($encoded)>2796208) {
                throw new RuntimeException('UC020b evidence body exceeds 2 MiB.',422);
            }
            $bytes=base64_decode($encoded,true);
            if($bytes===false||strlen($bytes)<1||strlen($bytes)>2097152) {
                throw new RuntimeException('UC020b evidence body is not valid base64.',422);
            }
            $payload['content_base64']=$encoded;
            unset($bytes);
        }
        return $payload;
    }

    /** Prevent storage ref, file bytes and internal reasons reaching browser. */
    public static function publicResult(string $action,array $result,string $uuid,?string $expectedDecision=null):array
    {
        $action=self::action($action);
        if(($result['uuid_validation']??null)!==$uuid) {
            throw new RuntimeException('UC020b SIF response is not bound to the case.',409);
        }
        if($action==='download')throw new RuntimeException('UC020b private document requires attachment transport.',422);
        // A signed SIF response is not a substitute for binding this exact
        // manual decision to the action requested by the authenticated user.
        if($action==='resolve' && (!in_array($expectedDecision,['APPROVED','REJECTED'],true)
            || ($result['status']??null)!==$expectedDecision)) {
            throw new RuntimeException('UC020b decision response differs from the approved request.',409);
        }
        if(in_array($action,['submit','resolve'],true)
            && !is_bool($result['idempotency_reused']??null)) {
            throw new RuntimeException('UC020b SIF idempotency proof is incomplete.',409);
        }
        $safe=['ok'=>true,'uuid_validation'=>$uuid];
        if($action==='preview'||$action==='submit') {
            if(!is_string($result['content_hash']??null)
                || preg_match('/^[a-f0-9]{64}$/D',$result['content_hash'])!==1
                || !in_array($result['mime_type']??null,['application/pdf','image/jpeg','image/png'],true)
                || !is_int($result['size_bytes']??null)
                || $result['size_bytes']<1||$result['size_bytes']>2097152) {
                throw new RuntimeException('UC020b SIF evidence result is incomplete.',503);
            }
            $safe['content_hash']=$result['content_hash'];
            $safe['mime_type']=$result['mime_type'];
            $safe['size_bytes']=$result['size_bytes'];
            if($action==='submit') {
                if(!in_array($result['storage_status']??null,['PREPARED','READY'],true)) {
                    throw new RuntimeException('UC020b evidence storage has uncertain status.',409);
                }
                $safe['storage_status']=$result['storage_status'];
                $safe['idempotency_reused']=$result['idempotency_reused'];
            }
        }else {
            if(!in_array($result['status']??null,['APPROVED','REJECTED'],true)
                || !in_array($result['projection_status']??null,['PENDING_PROJECTION','DONE'],true)) {
                throw new RuntimeException('UC020b manual decision is not durably confirmed.',409);
            }
            $safe['status']=$result['status'];
            $safe['projection_status']=$result['projection_status'];
            $safe['payment_enabled']=false;
            $safe['notification_sent']=false;
            $safe['idempotency_reused']=$result['idempotency_reused'];
        }
        return $safe;
    }

    /**
     * The UC-116 private download reply does not yet contain a case id. Bind
     * it to a separately authorized, signed preview of this exact validation.
     * Both calls must be made by the authenticated backend; no browser-supplied
     * hash can act as the preflight.
     */
    public static function assertDownloadMatchesPreview(array $download,array $preview,string $uuid):void
    {
        if(($preview['ok']??null)!==true
            ||($preview['uuid_validation']??null)!==$uuid
            ||!is_string($preview['content_hash']??null)
            ||preg_match('/^[a-f0-9]{64}$/D',$preview['content_hash'])!==1
            ||!in_array($preview['mime_type']??null,['application/pdf','image/jpeg','image/png'],true)
            ||!is_int($preview['size_bytes']??null)
            ||$preview['size_bytes']<1||$preview['size_bytes']>2097152
            ||array_key_exists('uuid_validation',$download)
                && ($download['uuid_validation']??null)!==$uuid
            ||($download['content_hash']??null)!==$preview['content_hash']
            ||($download['mime_type']??null)!==$preview['mime_type']
            ||($download['size_bytes']??null)!==$preview['size_bytes']) {
            throw new RuntimeException('UC020b private download differs from the authorized case preview.',409);
        }
    }
}
