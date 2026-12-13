<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$ready=false;$case='';$holderName='';
try {
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_CREDIT_SETTLEMENT_DEV_ENABLED')!=='1') {
        throw new RuntimeException('UC090_FAMILY_CREDIT_DISABLED',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allow=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_CREDIT_SETTLEMENT_SECRETARY_ROLES')?:'')))));
    if($allow===[]||array_intersect($roles,$allow)===[]
        ||in_array('EXTERNAL_CAMPUS',$roles,true)){
        throw new RuntimeException('UC090_CREDIT_ROLE_DENIED',403);
    }
    $csrf=$_SESSION['uc090_family_credit_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));
        $_SESSION['uc090_family_credit_csrf']=$csrf;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        $actual=array_keys($_POST);sort($actual,SORT_STRING);
        $expected=['action','case_id','csrf','holder_name','request_id'];
        if(($_POST['action']??null)==='confirm')$expected[]='confirmed';
        sort($expected,SORT_STRING);
        if($actual!==$expected
            ||!is_string($_POST['csrf']??null)
            ||!hash_equals($csrf,$_POST['csrf'])){
            throw new RuntimeException('UC090_CREDIT_CSRF_INVALID',403);
        }
        $action=$_POST['action']??null;
        if(!in_array($action,['preview','confirm','status'],true)){
            throw new RuntimeException('UC090_CREDIT_ACTION_INVALID',422);
        }
        $case=$_POST['case_id']??null;
        $holderName=$_POST['holder_name']??null;
        $requested=$_POST['request_id']??null;
        if(!is_string($requested)||($requested!==''
            && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$requested)!==1)){
            throw new RuntimeException('UC090_CREDIT_REQUEST_ID_INVALID',422);
        }
        if(!is_string($case)||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$case)!==1
            ||!is_string($holderName)||strlen($holderName)>180
            ||($action!=='status'&&(strlen(trim($holderName))<3
                ||trim($holderName)!==$holderName))){
            throw new RuntimeException('UC090_CREDIT_SCOPE_INVALID',422);
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $client=new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        );
        $previewState=$_SESSION['uc090_family_credit_preview']??null;
        $binding=hash('sha256',json_encode([$actor,$case,$holderName],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        if($action==='preview'){
            // Same case/holder preview does not silently replace a pending
            // settlement ID. Operator can use status on that ID.
            if(is_array($previewState)
                &&($previewState['binding']??null)===$binding){
                $request=$previewState['request_id'];
                if($requested!=='' && $requested!==$request){
                    throw new RuntimeException('UC090_CREDIT_PREVIOUS_REQUEST_UNRESOLVED',409);
                }
            }elseif($requested!==''){
                // Recover a stable, previously issued request in a new session;
                // the SIF terminal still checks the original case and payload.
                $request=$requested;
            }else{
                $bytes=random_bytes(16);$bytes[6]=chr((ord($bytes[6])&15)|64);
                $bytes[8]=chr((ord($bytes[8])&63)|128);
                $h=bin2hex($bytes);
                $request=substr($h,0,8).'-'.substr($h,8,4).'-'
                    .substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
            }
            $result=$client->call('settle-credit',$actor,$roles,[
                'action'=>'preview','case_id'=>$case,'holder_name'=>$holderName
            ]);
            if(($result['status']??null)!=='FAMILY_CREDIT_READY_PREVIEW'
                ||($result['case_id']??null)!==$case
                ||($result['financial_effect_authorized']??null)!==false
                ||($result['credit_recorded']??null)!==false
                ||!is_string($result['preview_fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['preview_fingerprint'])!==1){
                throw new RuntimeException('UC090_CREDIT_PREVIEW_ACK_INVALID',503);
            }
            $_SESSION['uc090_family_credit_preview']=[
                'binding'=>$binding,'case_id'=>$case,'holder_name'=>$holderName,
                'request_id'=>$request,'fingerprint'=>$result['preview_fingerprint'],
                'at'=>time(),'pending'=>true
            ];
        }else{
            if($action==='confirm' && (!is_array($previewState)
                ||($previewState['case_id']??null)!==$case
                ||($previewState['binding']??null)!==$binding
                ||!is_string($previewState['request_id']??null))){
                throw new RuntimeException('UC090_CREDIT_PREVIEW_MISSING',409);
            }
            $request=$previewState['request_id']??$requested;
            if(!is_string($request)||$request===''
                ||($requested!==''&&$requested!==$request)){
                throw new RuntimeException('UC090_CREDIT_ORIGINAL_REQUEST_REQUIRED',409);
            }
            $p=['action'=>$action,'case_id'=>$case,'request_id'=>$request];
            if($action==='confirm'){
                if(!is_int($previewState['at']??null)
                    ||$previewState['at']>time()
                    ||time()-$previewState['at']>1800
                    ||($_POST['confirmed']??null)!=='1'){
                    throw new RuntimeException('UC090_CREDIT_CONFIRM_REQUIRED',409);
                }
                $p['holder_name']=$holderName;
                $p['expected_fingerprint']=$previewState['fingerprint'];
            }
            $result=$client->call('settle-credit',$actor,$roles,$p);
            if(($result['case_id']??null)!==$case
                ||($result['financial_effect_authorized']??null)!==false
                ||!in_array($result['status']??null,
                    ['CANONICAL_EFFECTS_RECORDED','CHOICE_RECORDED_PENDING_SETTLEMENT'],true)){
                throw new RuntimeException('UC090_CREDIT_TERMINAL_ACK_INVALID',503);
            }
            if($result['status']==='CANONICAL_EFFECTS_RECORDED'){
                if(($result['choice']??null)!=='CREDIT_BALANCE'
                    ||!is_string($result['uuid_credit']??null)
                    ||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$result['uuid_credit'])!==1){
                    throw new RuntimeException('UC090_CREDIT_UUID_ACK_INVALID',503);
                }
                if(is_array($_SESSION['uc090_family_credit_preview']??null)){
                    $_SESSION['uc090_family_credit_preview']['pending']=false;
                }
            }
        }
    }
}catch(Throwable $errorObject){
    $status=(int)$errorObject->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    $error='No s’ha pogut confirmar el saldo familiar. Utilitzeu la consulta del mateix cas i REQUEST_ID; no creeu una nova petició abans de conciliar-ne el resultat.';
}
$esc=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $c):string=>intdiv($c,100).','.str_pad((string)($c%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Liquidació de saldo familiar</title><?= $presenceTag ?></head><body><main>
<h1>Saldo a favor del pagador original — UC090 familiar</h1>
<p>Només quan el pagador verificat ha escollit <strong>CREDIT_BALANCE</strong>
i totes les correccions fiscals estan registrades. El saldo canònic UC029
i la seva procedència exacta es registren en una sola transacció SIF.
No es mou cap import bancari.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'PENDENT') ?></h2>
<?php if(isset($result['amount_cents'])&&is_int($result['amount_cents'])): ?>
<p>Import: <?= $esc($money($result['amount_cents'])) ?></p><?php endif; ?>
<?php if(isset($result['uuid_credit'])): ?>
<p>Crèdit SIF: <code><?= $esc($result['uuid_credit']) ?></code></p><?php endif; ?>
<p>Petjada: <code><?= $esc($result['plan_hash']??'') ?></code></p>
<?php endif; ?>
<?php if($ready): ?>
<form action="uc090-liquidacio-saldo-familia.php" method="post">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>Cas immutable de pagador <input name="case_id" maxlength="77"
required value="<?= $esc($case) ?>"></label></p>
<p><label>REQUEST_ID original (per recuperar un ACK després de perdre la sessió)
<input name="request_id" maxlength="36"
value="<?= $esc($_SESSION['uc090_family_credit_preview']['request_id']??'') ?>"></label></p>
<p><label>Nom fiscal verificat del titular <input name="holder_name"
maxlength="180" required value="<?= $esc($holderName) ?>"></label></p>
<button name="action" value="preview">Previsualitzar saldo</button>
<button name="action" value="status" formnovalidate>Consultar petició original</button>
<?php if(($result['status']??null)==='FAMILY_CREDIT_READY_PREVIEW'): ?>
<p><label><input type="checkbox" name="confirmed" value="1">
Confirmo la identitat fiscal del titular i l'efecte econòmic de saldo.
És l'elecció del pagador, no una tria de Secretaria.</label></p>
<button name="action" value="confirm">Registrar saldo UC029 i procedència</button>
<?php endif; ?>
</form>
<?php endif; ?>
<p><a href="uc090-pla-liquidacio-familia.php">Tornar a la verificació de lots</a></p>
</main></body></html>
