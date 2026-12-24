<?php

declare(strict_types=1);
require_once __DIR__.'/TransitionalBusinessRuntime.php';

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
        'prepare-enrollment'=>'REQUEST_SENSITIVE_DISCOUNT',
        'review-state'=>'DECIDE_DISCOUNT',
        'resolve-without-evidence'=>'DECIDE_DISCOUNT',
        'payment-access'=>'PAYMENT_ACCESS',
        'request-case'=>'REQUEST_SENSITIVE_DISCOUNT',
    ];

    public static function assertEnabled(): void
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        require_once __DIR__.'/TransitionalBusinessRuntime.php';
        if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC020B_SECRETARIA_DEV_ENABLED')==='1')
            && !TransitionalBusinessRuntime::enabled('DISCOUNT')) {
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
        // READ the section to inspect an already granted case; WRITE to
        // request, submit or resolve. SIF rechecks an individual case grant.
        $permission=in_array($action,['preview','download'],true)
            ? 'READ' : 'WRITE';
        require_once __DIR__ . '/IntranetDiscountSectionAccess.php';
        return IntranetDiscountSectionAccess::actor($configOk,$permission);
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
        if(in_array($action,['prepare-enrollment','payment-access'],true)) {
            if($keys!==['action','csrfToken','id_insc']
                || !is_string($post['id_insc'])
                || preg_match('/^[1-9][0-9]{0,9}$/D',$post['id_insc'])!==1
                || (float)$post['id_insc']>2147483647) {
                throw new RuntimeException('UC020b enrollment identity invalid.',422);
            }
            return ['action'=>$action,'id_insc'=>(int)$post['id_insc']];
        }
        $allowed=['action','csrfToken','uuid_validation'];
        if($action==='submit')array_push($allowed,'content_base64','request_id');
        if($action==='resolve')array_push($allowed,'decision','content_hash','request_id');
        if($action==='resolve-without-evidence')array_push($allowed,'decision','reason','evidence_state_hash','request_id');
        sort($allowed);
        if($keys!==$allowed)throw new RuntimeException('UC020b evidence request has extra or missing fields.',422);
        $uuid=$post['uuid_validation'];
        if(!is_string($uuid) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$uuid)!==1) {
            throw new RuntimeException('UC020b validation UUID malformed.',422);
        }
        $payload=['action'=>$action,'uuid_validation'=>strtolower($uuid)];
        if(in_array($action,['preview','download','review-state'],true))return $payload;
        $requestId=$post['request_id'];
        if(!is_string($requestId)||preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$requestId)!==1) {
            throw new RuntimeException('UC020b stable business request id required.',422);
        }
        $payload['request_id']=$requestId;
        if($action==='resolve-without-evidence') {
            if($post['decision']!=='REJECTED'
                || !in_array($post['reason'],['NOT_PROVIDED','UNAVAILABLE','LEGACY_UNVERIFIED'],true)
                || !is_string($post['evidence_state_hash'])
                || preg_match('/^[a-f0-9]{64}$/D',$post['evidence_state_hash'])!==1) {
                throw new RuntimeException('UC020b administrative rejection is not explicit.',422);
            }
            $payload['decision']='REJECTED';
            $payload['reason']=$post['reason'];
            $payload['evidence_state_hash']=$post['evidence_state_hash'];
        }elseif($action==='resolve') {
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
        if(in_array($action,['resolve','resolve-without-evidence'],true) && (!in_array($expectedDecision,['APPROVED','REJECTED'],true)
            || ($action==='resolve-without-evidence' && $expectedDecision!=='REJECTED')
            || ($result['status']??null)!==$expectedDecision)) {
            throw new RuntimeException('UC020b decision response differs from the approved request.',409);
        }
        if(in_array($action,['submit','resolve','resolve-without-evidence'],true)
            && !is_bool($result['idempotency_reused']??null)) {
            throw new RuntimeException('UC020b SIF idempotency proof is incomplete.',409);
        }
        $safe=['ok'=>true,'uuid_validation'=>$uuid];
        if($action==='review-state') {
            $state=$result['evidence_state']??null;
            $allowed=$result['allowed_decisions']??null;
            if(!in_array($state,['REVIEWABLE','NOT_PROVIDED','UNAVAILABLE','LEGACY_UNVERIFIED','IN_PROGRESS'],true)
                ||!is_string($result['evidence_state_hash']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['evidence_state_hash'])!==1
                ||!is_array($allowed)||!array_is_list($allowed)||count($allowed)>2
                ||array_diff($allowed,['APPROVED','REJECTED'])!==[]
                ||count($allowed)!==count(array_unique($allowed))
                ||($state!=='REVIEWABLE'&&in_array('APPROVED',$allowed,true))) {
                throw new RuntimeException('UC020b review availability is not verified.',409);
            }
            return $safe+['evidence_state'=>$state,'evidence_state_hash'=>$result['evidence_state_hash'],'allowed_decisions'=>$allowed];
        }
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

    /** Case preparation and payment access are bound to the exact enrollment. */
    public static function enrollmentResult(string $action,array $result,int $id):array
    {
        if(($result['id_insc']??null)!==$id) {
            throw new RuntimeException('UC020b response enrollment changed.',409);
        }
        $safe=['ok'=>true,'id_insc'=>$id];
        if($action==='prepare-enrollment') {
            $uuid=$result['uuid_validation']??null;$actions=$result['allowed_actions']??null;
            if(!is_string($uuid)
                ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)!==1
                ||!in_array($result['status']??null,['PENDING','APPROVED','REJECTED'],true)
                ||!is_bool($result['needs_case_access']??null)
                ||!is_array($actions)||!array_is_list($actions)||count($actions)>20) {
                throw new RuntimeException('UC020b preparation response invalid.',409);
            }
            foreach($actions as $item) {
                if(!is_string($item)||preg_match('/^[A-Za-z0-9_:-]{2,80}$/D',$item)!==1) {
                    throw new RuntimeException('UC020b preparation permissions invalid.',409);
                }
            }
            return $safe+['uuid_validation'=>$uuid,'status'=>$result['status'],
                'needs_case_access'=>$result['needs_case_access'],'allowed_actions'=>$actions];
        }
        if($action!=='payment-access'||!is_bool($result['available']??null)
            ||($result['payment_created']??null)!==false||($result['notification_sent']??null)!==false) {
            throw new RuntimeException('UC020b payment access not confirmed.',409);
        }
        if(!$result['available']) {
            if(!in_array($result['reason']??null,['VALIDATION_PENDING','NO_PENDING_AMOUNT'],true)
                ||($result['url']??null)!==null) {
                throw new RuntimeException('UC020b payment availability invalid.',409);
            }
            return $safe+['available'=>false,'reason'=>$result['reason'],'url'=>null,'payment_created'=>false,'notification_sent'=>false];
        }
        $url=$result['url']??null;$parts=is_string($url)?parse_url($url):false;
        if(!is_array($parts)||($parts['scheme']??null)!=='https'||($parts['host']??null)!==TransitionalBusinessRuntime::payHost()
            ||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])
            ||strlen($url)>8192||strpbrk($url,"\r\n\0")!==false
            ||!is_int($result['expires_in_seconds']??null)
            ||$result['expires_in_seconds']<1||$result['expires_in_seconds']>86400) {
            throw new RuntimeException('UC020b payment URL is not a verified DEV access.',409);
        }
        return $safe+['available'=>true,'url'=>$url,'expires_in_seconds'=>$result['expires_in_seconds'],
            'payment_created'=>false,'notification_sent'=>false];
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

