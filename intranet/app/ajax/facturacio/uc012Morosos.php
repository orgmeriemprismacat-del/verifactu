<?php
declare(strict_types=1);

require_once dirname(__DIR__,2).'/Uc012DefaulterAccess.php';
require_once dirname(__DIR__,2).'/Uc012DefaulterReadModel.php';
require_once dirname(__DIR__,2).'/SifInternalApiClient.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST'); throw new RuntimeException('Mètode no permès',405);
    }
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $input=Uc002PaymentAccess::readJson((string)file_get_contents('php://input'),(string)($_SERVER['CONTENT_TYPE']??''));
    $action=$input['action']??null;
    if (!in_array($action,['list','preview','prepare','register','deliver','reconcile_receipt'],true)) throw new RuntimeException('Acció no vàlida',422);
    [$user,$canWrite,$actor,$roles]=Uc012DefaulterAccess::open(in_array($action,['prepare','register','deliver','reconcile_receipt'],true));
    IntranetMutationCsrf::assertValid(ClaimLegacyMutationGuard::CSRF_SCOPE,$_SERVER);
    $_SESSION['dev_seen_at']=time();
    if ($action==='deliver') {
        if (count($input)!==4 || ($input['confirmed']??null)!==true
            || !is_string($input['uuid_notification']??null)
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$input['uuid_notification'])
            || !in_array($input['mode']??null,['dry_run','send_qa','reconcile','copy_dry_run','copy_send_qa','retry_pre_send'],true)
            )
            throw new RuntimeException('Avís no vàlid',422);
        $out=SifInternalApiClient::forDefaulterClaims()->deliverDefaulterNotice($actor,$roles,$input['uuid_notification'],$input['mode']);
        $status=(int)($out['_http_status']??503);
        http_response_code($status>=200&&$status<=599?$status:503);
        echo json_encode(['ok'=>($out['ok']??false)===true,'status'=>$out['status']??'UNCONFIRMED',
            'copy_status'=>$out['copy_status']??null,'stage'=>$out['stage']??null,'reference'=>$out['reference']??null,'uuid_notification'=>$out['uuid_notification']??null],JSON_THROW_ON_ERROR);
        return;
    }
    if ($action==='reconcile_receipt') {
        if (count($input)!==6 || !in_array($input['scope']??null,['single','shared'],true) || ($input['confirmed']??null)!==true || getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')!=='1'
            || !is_string($input['amount']??null) || !preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$input['amount']) || $input['amount']==='0.00'
            || !is_string($input['receipt']??null) || !preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$input['receipt']))
            throw new RuntimeException('Conciliació no vàlida',422);
        $id=ClaimLegacyMutationGuard::positiveInscriptionId($input['id']??null);
        if ($input['scope']==='shared') {
            $out=(new SifInternalApiClient())->reconcileSharedDefaulterReceipt($actor,$roles,$id,$input['receipt'],$input['amount']);
            $ok=($out['ok']??false)===true && ($out['status']??null)==='RECONCILED';
            http_response_code($ok?200:409);
            echo json_encode(['ok'=>$ok,'status'=>$ok?'RECONCILED':'RECONCILIATION_REQUIRED',
                'payment_id'=>$ok?($out['payment_id']??null):null,'case_closed'=>$ok&&($out['case_closed']??false)===true],JSON_THROW_ON_ERROR);
            return;
        }
        $out=(new SifInternalApiClient())->reconcileDefaulterReceipt($actor,$roles,$id,$input['receipt'],$input['amount']);
        $payment=$out['payment']??null;
        $ok=($out['ok']??false)===true && is_array($payment) && ($payment['reconciled_existing']??false)===true
            && in_array($payment['legacy_payment_sync']['status']??null,['PAID','PARTIALLY_PAID'],true)
            && ($payment['debt_claim_resolution']['ok']??false)===true;
        http_response_code($ok?200:409);
        echo json_encode(['ok'=>$ok,'status'=>$ok?'RECONCILED':'RECONCILIATION_REQUIRED',
            'payment_id'=>$ok?$payment['uuid_payment']:null],JSON_THROW_ON_ERROR);
        return;
    }
    $category=$input['category']??null;
    if (!is_string($category)||!isset(Uc012DefaulterReadModel::LABELS[$category])) throw new RuntimeException('Casuística no vàlida',422);
    if ($action==='list') {
        if (count($input)!==5 || !is_string($input['search']??null) || !is_string($input['sort']??null) || !is_int($input['page']??null))
            throw new RuntimeException('Filtre no vàlid',422);
        $out=['ok'=>true]+Uc012DefaulterReadModel::listing($category,$input['search'],$input['sort'],$input['page']);
    } else {
        $id=ClaimLegacyMutationGuard::positiveInscriptionId($input['id']??null);
        $sif=in_array($action,['preview','prepare'],true)?SifInternalApiClient::forDefaulterClaims():new SifInternalApiClient();
        if ($action==='preview') {
            if (count($input)!==3) throw new RuntimeException('Petició no vàlida',422);
            $out=$sif->defaulterCommand($actor,$roles,$id,$category);
            $out['can_prepare']=$canWrite && ($out['can_prepare']??false)===true;
            $out['can_register']=$canWrite && getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')==='1' && ($out['can_register']??false)===true;
        } else {
            if (!is_string($input['fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['fingerprint'])||($input['confirmed']??null)!==true)
                throw new RuntimeException('Cal verificar i confirmar la inscripció',422);
            if ($action==='prepare') {
                if (count($input)!==5) throw new RuntimeException('Petició no vàlida',422);
                $out=$sif->defaulterCommand($actor,$roles,$id,$category,$input['fingerprint']);
            } else {
                if (count($input)!==8 || getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')!=='1') throw new RuntimeException('Cobrament no disponible',503);
                $amount=$input['amount']??null; $receipt=$input['receipt']??null; $movement=$input['movement_date']??null;
                if (!is_string($amount)||!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$amount)||$amount==='0.00'
                    || !is_string($receipt)||!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$receipt)
                    || !is_string($movement)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$movement))
                    throw new RuntimeException('Import, referència bancària o data no vàlids',422);
                $date=new DateTimeImmutable($movement,new DateTimeZone('Europe/Madrid'));
                if ($date->format('Y-m-d\TH:i')!==$movement || $date>new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))
                    throw new RuntimeException('Data de moviment no vàlida',422);
                $preview=$sif->defaulterCommand($actor,$roles,$id,$category);
                if (($preview['id']??null)!==$id || ($preview['category']??null)!==$category || ($preview['status']??null)!=='PREVIEW' || ($preview['_http_status']??0)!==200 || ($preview['ok']??false)!==true || ($preview['can_register']??false)!==true
                    || !is_string($preview['fingerprint']??null) || !hash_equals($preview['fingerprint'],$input['fingerprint'])
                    || !is_string($preview['invoice_uuid']??null)) throw new RuntimeException('Saldo o expedient canviat; cal conciliació',409);
                $cents=static function(string $value): int {
                    if (!preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$value,$m)) throw new RuntimeException('Import no vàlid',422);
                    return (int)$m[1]*100+(int)$m[2];
                };
                if (!is_string($preview['pending']??null)||$cents($amount)>$cents($preview['pending']))
                    throw new RuntimeException('Import superior al pendent verificat',409);
                // No invoice, case, actor or payment method chosen by browser.
                $out=$sif->registerDefaulterReceipt($actor,$roles,$id,$preview['invoice_uuid'],$receipt,[
                    'amount'=>$amount,'movement_date'=>$date->format('Y-m-d H:i:s'),'method'=>'TRANSFERENCIA',
                ]);
                $payment=$out['payment']??null;
                $synced=is_array($payment) && in_array($payment['legacy_payment_sync']['status']??null,['PAID','PARTIALLY_PAID'],true);
                $resolved=is_array($payment) && ($payment['debt_claim_resolution']['ok']??false)===true;
                $out=[
                    'ok'=>($out['ok']??false)===true && $synced && $resolved,
                    'status'=>($out['ok']??false)===true && $synced && $resolved ? 'REGISTERED'
                        : ((($out['payment_persisted']??false)===true || (is_array($payment)&&(!$synced||!$resolved)))
                            ? 'RECONCILIATION_REQUIRED':'UNCONFIRMED'),
                    'payment_id'=>is_array($payment)?($payment['uuid_payment']??null):null,
                    'projection'=>is_array($payment)?($payment['legacy_payment_sync']['status']??null):null,
                    'case_closed'=>($payment['debt_claim_resolution']['case_closed']??null)===true,
                    '_http_status'=>$out['_http_status']??503,
                ];
            }
        }
        $status=(int)($out['_http_status']??503);
        unset($out['_http_status']);
        http_response_code($status>=200&&$status<=599?$status:503);
        if (($out['ok']??null)!==true) {
            // No internal exception, credential, email or raw ledger is reflected.
            $out=array_intersect_key($out,array_flip(['ok','status','payment_id','projection','case_closed','stage','reference']));
            $out['ok']=false;
        }
    }
    echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[400,401,403,405,409,413,415,422,503],true)?$status:503);
    error_log('UC012 FAC028 failure class='.get_class($e).' code='.$status);
    echo json_encode(['ok'=>false,'status'=>'UNCONFIRMED','message'=>'Operació no confirmada. Revisa l’estat abans de repetir.'],JSON_UNESCAPED_UNICODE);
}
