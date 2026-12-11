<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$ready=false;$case='';
try {
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_REFUND_SETTLEMENT_DEV_ENABLED')!=='1'){
        throw new RuntimeException('UC090_FAMILY_REFUND_DISABLED',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_REFUND_SETTLEMENT_SECRETARY_ROLES')?:'')))));
    if($allowed===[]||array_intersect($roles,$allowed)===[]
        ||in_array('EXTERNAL_CAMPUS',$roles,true)){
        throw new RuntimeException('UC090_REFUND_ROLE_DENIED',403);
    }
    $csrf=$_SESSION['uc090_family_refund_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));
        $_SESSION['uc090_family_refund_csrf']=$csrf;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        $action=$_POST['action']??null;
        $expected=['action','case_id','csrf','request_id'];
        if($action==='confirm')$expected[]='confirmed';
        $actual=array_keys($_POST);sort($actual,SORT_STRING);sort($expected,SORT_STRING);
        if($actual!==$expected||!is_string($_POST['csrf']??null)
            ||!hash_equals($csrf,$_POST['csrf'])
            ||!in_array($action,['preview','confirm','status'],true)){
            throw new RuntimeException('UC090_REFUND_REQUEST_OR_CSRF_INVALID',403);
        }
        $case=$_POST['case_id']??null;
        $requested=$_POST['request_id']??null;
        if(!is_string($requested)||($requested!==''
            &&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $requested)!==1)){
            throw new RuntimeException('UC090_REFUND_REQUEST_ID_INVALID',422);
        }
        if(!is_string($case)
            ||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$case)!==1){
            throw new RuntimeException('UC090_REFUND_CASE_INVALID',422);
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $client=new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:''));
        $binding=hash('sha256',json_encode([$actor,$case],JSON_THROW_ON_ERROR));
        $stored=$_SESSION['uc090_family_refund_review']??null;
        if($action==='preview'){
            $result=$client->call('settle-refund',$actor,$roles,
                ['action'=>'preview','case_id'=>$case]);
            if(($result['status']??null)!=='FAMILY_REFUND_CONFIRMED_READY_PREVIEW'
                ||($result['case_id']??null)!==$case
                ||($result['financial_effect_authorized']??null)!==false
                ||($result['bank_refund_executed_by_this_service']??null)!==false
                ||($result['refund_registered']??null)!==false
                ||!is_string($result['preview_fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['preview_fingerprint'])!==1
                ||!is_string($result['settlement_request_id']??null)
                ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                    $result['settlement_request_id'])!==1){
                throw new RuntimeException('UC090_REFUND_BANK_PREVIEW_INVALID',503);
            }
            if((is_array($stored)&&($stored['binding']??null)===$binding
                    &&($stored['request_id']??null)!==$result['settlement_request_id'])
                ||($requested!==''&&$requested!==$result['settlement_request_id'])){
                throw new RuntimeException('UC090_REFUND_CHANGED_BANK_REFERENCE_REVIEW',409);
            }
            $_SESSION['uc090_family_refund_review']=[
                'binding'=>$binding,'case_id'=>$case,
                'request_id'=>$result['settlement_request_id'],
                'fingerprint'=>$result['preview_fingerprint'],
                'at'=>time(),'pending'=>true];
        }else{
            if($action==='confirm'&&(!is_array($stored)
                ||($stored['binding']??null)!==$binding
                ||($stored['case_id']??null)!==$case
                ||!is_string($stored['request_id']??null))){
                throw new RuntimeException('UC090_REFUND_SIGNED_PREVIEW_REQUIRED',409);
            }
            $originalRequest=$stored['request_id']??$requested;
            if(!is_string($originalRequest)||$originalRequest===''
                ||($requested!==''&&$originalRequest!==$requested)){
                throw new RuntimeException('UC090_REFUND_ORIGINAL_SIGNED_REQUEST_REQUIRED',409);
            }
            if($action==='confirm'){
                if(!is_int($stored['at']??null)||$stored['at']>time()
                    ||time()-$stored['at']>1800
                    ||($_POST['confirmed']??null)!=='1'){
                    throw new RuntimeException('UC090_REFUND_EXPLICIT_CONFIRM_REQUIRED',409);
                }
            }
            $payload=['action'=>$action,'case_id'=>$case,
                'request_id'=>$originalRequest];
            if($action==='confirm'){
                $payload['expected_fingerprint']=$stored['fingerprint'];
            }
            $result=$client->call('settle-refund',$actor,$roles,$payload);
            if(($result['case_id']??null)!==$case
                ||($result['financial_effect_authorized']??null)!==false
                ||($result['bank_refund_executed_by_this_service']??null)!==false
                ||!in_array($result['status']??null,[
                    'REFUND_AWAITING_CANONICAL_LEDGER','CANONICAL_EFFECTS_RECORDED'],true)){
                throw new RuntimeException('UC090_REFUND_TERMINAL_ACK_INVALID',503);
            }
            if($result['status']==='CANONICAL_EFFECTS_RECORDED'){
                if(($result['choice']??null)!=='REFUND'
                    ||!is_string($result['refund_uuid_payment']??null)
                    ||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',
                        $result['refund_uuid_payment'])!==1){
                    throw new RuntimeException('UC090_REFUND_UUID_ACK_INVALID',503);
                }
                if(is_array($_SESSION['uc090_family_refund_review']??null)){
                    $_SESSION['uc090_family_refund_review']['pending']=false;
                }
            }
        }
    }
}catch(Throwable $e){
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    $error='Devolució no confirmada. Cal verificar el comprovant bancari independent i consultar sempre el mateix REQUEST_ID abans de repetir.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $c):string=>intdiv($c,100).','.str_pad((string)($c%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Devolució familiar ja confirmada externament</title><?= $presenceTag ?></head><body><main>
<h1>Registrar devolució familiar al SIF</h1>
<p>Aquesta pantalla <strong>no transfereix diners</strong>. Només registra al SIF
un retorn extern que ja s'ha produït i que un verificador independent
ha confirmat i signat. Mai accepta imports, compte, pagador ni referències
bancàries del formulari.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'PENDENT') ?></h2>
<?php if(isset($result['amount_cents'])&&is_int($result['amount_cents'])): ?>
<p>Import ja retornat segons evidència: <?= $esc($money($result['amount_cents'])) ?></p>
<?php endif; ?>
<?php if(isset($result['refund_uuid_payment'])): ?>
<p>REFUND SIF: <code><?= $esc($result['refund_uuid_payment']) ?></code></p>
<?php endif; ?>
<p>Hash pla: <code><?= $esc($result['plan_hash']??'') ?></code></p>
<?php endif; ?>
<?php if($ready): ?>
<form action="uc090-liquidacio-devolucio-familia.php" method="post">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>Cas immutable del pagador
<input name="case_id" maxlength="77" required value="<?= $esc($case) ?>"></label></p>
<p><label>REQUEST_ID original de la devolució bancària (per recuperar una sessió perduda)
<input name="request_id" maxlength="36"
value="<?= $esc($_SESSION['uc090_family_refund_review']['request_id']??'') ?>"></label></p>
<button name="action" value="preview">Comprovar retorn bancari ja signat</button>
<button name="action" value="status" formnovalidate>Consultar registre original</button>
<?php if(($result['status']??null)==='FAMILY_REFUND_CONFIRMED_READY_PREVIEW'): ?>
<p><label><input type="checkbox" name="confirmed" value="1">
Confirmo que l'atestat bancari independent identifica aquest pagador,
la transferència ja executada i el repartiment exacte. Aquesta acció
registra el retorn, no n'ordena cap de nou.</label></p>
<button name="action" value="confirm">Registrar REFUND UC028 en SIF</button>
<?php endif; ?>
</form>
<?php endif; ?>
<p><a href="uc090-pla-liquidacio-familia.php">Tornar al pla per pagador</a></p>
</main></body></html>
