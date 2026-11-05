<?php
declare(strict_types=1);

// UC-023 signed fiscal preview and immutable operator approval.
// The page and this endpoint remain HARD 503 before session or SIF access.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE',
    'fiscal_approval_recorded'=>false,'creates_invoice'=>false,
    'creates_payment'=>false],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
return;

$root=dirname((dirname(__DIR__, 3) . '/ajax/alumnes'),2);
require_once $root.'/Uc002PaymentAccess.php';
require_once $root.'/IntranetMutationCsrf.php';
require_once $root.'/LegacyInvoiceMutationAuthorization.php';
require_once $root.'/Uc023WebEnrollmentIdpagReader.php';
require_once $root.'/Uc023FiscalApprovalSessionJournal.php';
require_once $root.'/ConnexioWeb.php';
require_once $root.'/SifInternalApiClient.php';

$web=null;
$dispatchStarted=false;
try {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST') {
        throw new RuntimeException('Només POST és admès',405);
    }
    [$actorId,$roles]=Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE,$_SERVER);
    $input=Uc002PaymentAccess::readJson(
        (string)file_get_contents('php://input',false,null,0,8193),
        (string)($_SERVER['CONTENT_TYPE']??'')
    );
    $action=$input['action']??null;
    if (!in_array($action,['PREVIEW','CONFIRM'],true)
        || !is_array($input['draft']??null)
        || ($action==='PREVIEW' && array_keys($input)!==['action','draft'])
        || ($action==='CONFIRM' && array_keys($input)
            !==['action','draft','expected_fingerprint','confirmed_fiscal_snapshot'])) {
        throw new InvalidArgumentException('Sol·licitud fiscal desconeguda',422);
    }
    $draft=$input['draft'];
    $mode=$draft['billing_mode']??null;
    $keys=['id_insc','amount','billing_mode'];
    if ($mode==='SAVED_ENTITY') {
        array_push($keys,'billing_entity_id','billing_province');
    } elseif ($mode==='ORIGINAL') {
        $keys[]='billing_province';
    } elseif ($mode==='CUSTOM') {
        $keys[]='billing_custom';
    } else {
        throw new InvalidArgumentException('Mode fiscal no admès',422);
    }
    if (array_diff(array_keys($draft),$keys)!==[]
        || array_diff($keys,array_keys($draft))!==[]
        || !is_string($draft['amount'])) {
        throw new InvalidArgumentException('Esborrany fiscal incomplet o amb identitat aliena',422);
    }
    $web=new ConnexioWeb();
    $web->connectarBD();
    $identity=(new Uc023WebEnrollmentIdpagReader())->lookup($web,$draft['id_insc']);
    // Never send browser-supplied IDPAG or UUID_OPERATION. Intranet re-reads
    // the WEB row; PAY independently verifies CURS_PAYMENT and fiscal data.
    $proposal=[
        'action'=>$action,'id_insc'=>$identity['id_insc'],
        'idpag'=>$identity['idpag'],'amount'=>$draft['amount'],
        'billing_mode'=>$mode
    ];
    if ($mode==='SAVED_ENTITY') {
        $proposal['billing_entity_id']=$draft['billing_entity_id'];
        $proposal['billing_province']=$draft['billing_province'];
    } elseif ($mode==='ORIGINAL') {
        $proposal['billing_province']=$draft['billing_province'];
    } else {
        $proposal['billing_custom']=$draft['billing_custom'];
    }

    $client=new SifInternalApiClient();
    if ($action==='PREVIEW') {
        $amountRaw = $proposal['amount'];
        if (!is_string($amountRaw)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $amountRaw) !== 1) {
            throw new InvalidArgumentException('Import fiscal exacte no vàlid',422);
        }
        [$whole,$fraction] = array_pad(explode('.', $amountRaw,2),2,'');
        $expectedAmount = $whole . '.' . str_pad($fraction,2,'0',STR_PAD_RIGHT);
        $result=$client->uc023FiscalApproval((string)$actorId,(array)$roles,$proposal);
        if (($result['_http_status']??null)!==200 || ($result['ok']??null)!==true
            || ($result['status']??null)!=='SIF_FISCAL_PREVIEW_ONLY'
            || ($result['fiscal_approval_recorded']??null)!==false
            || ($result['creates_invoice']??null)!==false
            || ($result['creates_payment']??null)!==false
            || ($result['inscription_id']??null)!==$identity['id_insc']
            || ($result['idpag']??null)!==$identity['idpag']
            || ($result['receipt_amount']??null)!==$expectedAmount
            || !is_string($result['uuid_operation']??null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
                $result['uuid_operation'])!==1
            || !is_string($result['fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$result['fingerprint'])!==1
            || !is_array($result['billing']??null)
            || !is_array($result['tax']??null)
            || !is_array($result['product']??null)) {
            throw new RuntimeException('Proposta fiscal SIF incompleta o contradictòria',409);
        }
        Uc023FiscalApprovalSessionJournal::recordPreview(
            $_SESSION,(string)$actorId,$proposal,$result['fingerprint'],
            $result['uuid_operation']
        );
        http_response_code(200);
        echo json_encode([
            'ok'=>true,'status'=>'SIF_FISCAL_PREVIEW_ONLY',
            'fingerprint'=>$result['fingerprint'],
            'billing'=>$result['billing'],'product'=>$result['product'],'tax'=>$result['tax'],
            'fiscal_approval_recorded'=>false,
            'creates_invoice'=>false,'creates_payment'=>false,
        ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        return;
    }
    if (($input['confirmed_fiscal_snapshot']??null)!==true
        || !is_string($input['expected_fingerprint']??null)) {
        throw new InvalidArgumentException('Cal confirmar explícitament la proposta fiscal',422);
    }
    $fingerprint=$input['expected_fingerprint'];
    $requestId=Uc023FiscalApprovalSessionJournal::reserveConfirmation(
        $_SESSION,(string)$actorId,$proposal,$fingerprint
    );
    $proposal['confirmed_fiscal_snapshot']=true;
    $proposal['expected_fingerprint']=$fingerprint;
    $proposal['request_id']=$requestId;
    // An ACK timeout is never permission to generate a different request ID.
    if (session_status()===PHP_SESSION_ACTIVE && !session_write_close()) {
        throw new RuntimeException('No s’ha pogut custodiar la confirmació original',503);
    }
    $dispatchStarted=true;
    $result=$client->uc023FiscalApproval((string)$actorId,(array)$roles,$proposal);
    if (($result['_http_status']??null)!==200
        || ($result['ok']??null)!==true
        || !in_array($result['status']??null,
            ['FISCAL_APPROVAL_RECORDED','FISCAL_APPROVAL_REUSED'],true)
        || ($result['fingerprint']??null)!==$fingerprint
        || !is_string($result['uuid_operation']??null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $result['uuid_operation'])!==1
        || ($result['creates_invoice']??null)!==false
        || ($result['creates_payment']??null)!==false
        || !is_bool($result['idempotency_reused']??null)) {
        throw new RuntimeException('Aprovació fiscal pendent de conciliació SIF',409);
    }
    // This check happens AFTER the remote SIF may have COMMITTED.
    // A divergent ACK is UNCERTAIN, never safe to reissue a new request.
    Uc023FiscalApprovalSessionJournal::assertConfirmationAck(
        $_SESSION,(string)$actorId,$proposal,$fingerprint,$requestId,
        $result['uuid_operation']
    );
    http_response_code(200);
    echo json_encode([
        'ok'=>true,'status'=>'SIF_FISCAL_APPROVAL_RECORDED',
        'fingerprint'=>$fingerprint,
        'uuid_operation'=>$result['uuid_operation']??null,
        'fiscal_approval_recorded'=>true,
        'creates_invoice'=>false,'creates_payment'=>false,
        'payment_authorized'=>false,'invoice_issued'=>false,
        'retry_payment'=>false
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $status=(int)$e->getCode();
    if ($status<400||$status>599) $status=503;
    http_response_code($status);
    echo json_encode([
        'ok'=>false,
        'status'=>$dispatchStarted?'FISCAL_APPROVAL_UNCONFIRMED':'FISCAL_APPROVAL_NOT_SENT',
        'fiscal_approval_recorded'=>$dispatchStarted?null:false,
        'reconciliation_required'=>$dispatchStarted,
        'creates_invoice'=>false,'creates_payment'=>false,
        'retry_payment'=>false,
        'error'=>$status>=500?'Cal conciliar l’aprovació al SIF':$e->getMessage()
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} finally {
    if ($web instanceof ConnexioWeb) $web->desconectarBD();
}
