<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

try {
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST'); throw new RuntimeException('Method not allowed.',405);
    }
    require_once dirname(__DIR__, 3).'/app/UC020bGrantOwnerAccess.php';
    UC020bGrantOwnerAccess::assertEnabled();
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>4096) {
        throw new RuntimeException('UC020b owner request too large.',422);
    }
    require dirname(__DIR__, 3).'/app/inc/comprovarSessio.php';
    [$actor,$roles]=UC020bGrantOwnerAccess::actor((bool)($configOk??false));
    require_once dirname(__DIR__, 3).'/app/UC020bSecretaryEvidenceGate.php';
    UC020bSecretaryEvidenceGate::csrf(
        $_SESSION['csrf_uc020b_evidence']??null,$_POST['csrfToken']??null
    );
    $keys=array_keys($_POST);sort($keys);
    $action=$_POST['action']??null;
    if($action==='list') {
        if($keys!==['action','csrfToken']) {
            throw new RuntimeException('UC020b owner list request invalid.',422);
        }
        $payload=['action'=>'list'];
    }elseif($action==='lookup') {
        if($keys!==['action','csrfToken','id_insc']
            || !is_string($_POST['id_insc'])
            || preg_match('/^[1-9][0-9]{0,9}$/D',$_POST['id_insc'])!==1
            || (int)$_POST['id_insc']>2147483647) {
            throw new RuntimeException('UC020b owner lookup invalid.',422);
        }
        $payload=['action'=>'lookup','id_insc'=>(int)$_POST['id_insc']];
    }elseif($action==='grant-current-case') {
        if($keys!==['action','csrfToken','id_insc','uuid_validation']
            || !is_string($_POST['id_insc'])
            || preg_match('/^[1-9][0-9]{0,9}$/D',$_POST['id_insc'])!==1
            || (int)$_POST['id_insc']>2147483647
            || !is_string($_POST['uuid_validation'])
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$_POST['uuid_validation'])!==1) {
            throw new RuntimeException('UC020b owner current case invalid.',422);
        }
        // The SIF owner endpoint chooses the current actor, approved roles and
        // 96-hour (four-day) review/projection access. None of those permissions come from the browser;
        // this does not extend the short-lived WEB SUBMIT_EVIDENCE upload grant.
        require_once dirname(__DIR__, 3).'/app/IntranetDiscountSectionAccess.php';
        [$sectionActor,$sectionRoles]=IntranetDiscountSectionAccess::actor((bool)($configOk??false),'WRITE');
        if(!hash_equals($actor,$sectionActor)) {
            throw new RuntimeException('UC020b owner section identity differs.',403);
        }
        $roles=array_values(array_unique(array_merge($roles,$sectionRoles)));
        $payload=['action'=>'grant-current-case','id_insc'=>(int)$_POST['id_insc'],
            'uuid_validation'=>$_POST['uuid_validation']];
    }elseif(in_array($action,['grant','revoke'],true)) {
        if($keys!==['access_action','action','actor_target','csrfToken','hours','role_target','uuid_validation']
            || !is_string($_POST['hours'])
            || preg_match('/^[1-9][0-9]{0,2}$/D',$_POST['hours'])!==1
            || (int)$_POST['hours']>720
            || !is_string($_POST['uuid_validation'])
            || !is_string($_POST['actor_target'])
            || !is_string($_POST['role_target'])
            || !is_string($_POST['access_action'])
            || (!in_array($_POST['access_action'],['READ_EVIDENCE','DECIDE_DISCOUNT'],true)
                && !($action==='revoke' && $_POST['access_action']==='SUBMIT_EVIDENCE')
                && preg_match('/^PROJECTION:(?:inspect|bind-approved-amount|prepare|acknowledge|complete|reconcile|reconcile-notification)$/D',$_POST['access_action'])!==1)) {
            throw new RuntimeException('UC020b owner grant fields invalid.',422);
        }
        $payload=[
            'action'=>$action,
            'uuid_validation'=>$_POST['uuid_validation'],
            'actor'=>$_POST['actor_target'],
            'role'=>$_POST['role_target'],
            'grant_action'=>$_POST['access_action'],
            'hours'=>(int)$_POST['hours'],
        ];
    }else throw new RuntimeException('UC020b owner action invalid.',422);
    require_once dirname(__DIR__, 3).'/app/SifInternalUc020bGrantAdminClient.php';
    $client=new SifInternalUc020bGrantAdminClient(
        (string)(getenv('SIF_UC020B_GRANT_ADMIN_KEY_ID')?:''),
        (string)(getenv('SIF_UC020B_GRANT_ADMIN_SECRET')?:'')
    );
    $result=$client->call($actor,$roles,$payload);
    if($action==='list') {
        $rows=$result['entries']??null;
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>30
            ||!is_bool($result['has_more']??null)) {
            throw new RuntimeException('UC020b owner pending list unverified.',409);
        }
        $reply=['entries'=>[],'has_more'=>$result['has_more']];
        foreach($rows as $row) {
            if(!is_array($row)||!is_int($row['id_insc']??null)
                ||$row['id_insc']<1||$row['id_insc']>2147483647
                ||!is_string($row['uuid_validation']??null)
                ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$row['uuid_validation'])!==1) {
                throw new RuntimeException('UC020b owner pending case inconsistent.',409);
            }
            $reply['entries'][]=[
                'id_insc'=>$row['id_insc'],
                'uuid_validation'=>$row['uuid_validation'],
            ];
        }
    }elseif($action==='lookup') {
        if(!is_string($result['uuid_validation']??null)
            || preg_match('/^[a-f0-9-]{36}$/D',$result['uuid_validation'])!==1
            || !is_string($result['uuid_operation']??null)
            || preg_match('/^[a-f0-9-]{36}$/D',$result['uuid_operation'])!==1
            || !in_array($result['status']??null,['PENDING','APPROVED','REJECTED'],true)
            || !is_bool($result['evidence_ready']??null)) {
            throw new RuntimeException('UC020b owner lookup result not verified.',409);
        }
        $reply=[
            'uuid_validation'=>$result['uuid_validation'],
            'uuid_operation'=>$result['uuid_operation'],
            'status'=>$result['status'],'evidence_ready'=>$result['evidence_ready'],
        ];
    }elseif($action==='grant-current-case') {
        if(($result['id_insc']??null)!==$payload['id_insc']
            || !is_string($result['uuid_validation']??null)
            || !hash_equals($payload['uuid_validation'],$result['uuid_validation'])
            || ($result['access_prepared']??null)!==true) {
            throw new RuntimeException('UC020b owner current case result unverified.',409);
        }
        $reply=['id_insc'=>$payload['id_insc'],'uuid_validation'=>$payload['uuid_validation'],
            'access_prepared'=>true];
    }else{
        foreach(['allowed','already_granted','applied','revoked'] as $field) {
            if(!is_bool($result[$field]??null)) {
                throw new RuntimeException('UC020b owner change result not verified.',409);
            }
        }
        $reply=[
            'allowed'=>$result['allowed'],
            'already_granted'=>$result['already_granted'],
            'applied'=>$result['applied'],
            'revoked'=>$result['revoked'],
        ];
    }
    echo json_encode(['ok'=>true,'result'=>$reply],JSON_THROW_ON_ERROR);
}catch(Throwable $error) {
    $status=(int)$error->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    echo '{"ok":false,"code":"UC020B_OWNER_ACTION_UNAVAILABLE"}';
}
