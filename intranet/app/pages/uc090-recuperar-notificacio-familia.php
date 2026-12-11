<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'");
$error=null;$result=null;$ready=false;$values=[];
try{
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_DEV_ENABLED')!=='1'){
        throw new RuntimeException('UC090_RECOVERY_DISABLED',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('UC090_METHOD_INVALID',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_SECRETARY_ROLES')?:'')))));
    if($allowed===[]||array_intersect($roles,$allowed)===[]
        ||in_array('EXTERNAL_CAMPUS',$roles,true)){
        throw new RuntimeException('UC090_RECOVERY_ROLE_DENIED',403);
    }
    $csrf=$_SESSION['uc090_family_notification_recovery_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));
        $_SESSION['uc090_family_notification_recovery_csrf']=$csrf;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        $action=$_POST['action']??null;
        if(!in_array($action,['inspect','preview','confirm'],true))
            throw new RuntimeException('UC090_RECOVERY_ACTION_INVALID',422);
        $expected=['csrf','action','case_id','request_id','provider_ref',
            'evidence_ref','evidence_hash','evidence_size','review_statement'];
        if($action==='confirm')$expected[]='confirmed';
        $actual=array_keys($_POST);sort($actual,SORT_STRING);sort($expected,SORT_STRING);
        if($actual!==$expected||!is_string($_POST['csrf']??null)
            ||!hash_equals($csrf,$_POST['csrf'])){
            throw new RuntimeException('UC090_RECOVERY_CSRF_OR_FIELDS_INVALID',403);
        }
        foreach(['case_id','request_id','provider_ref','evidence_ref',
            'evidence_hash','evidence_size','review_statement'] as $field){
            if(!is_string($_POST[$field]??null)||strlen($_POST[$field])>2000)
                throw new RuntimeException('UC090_RECOVERY_FIELD_INVALID',422);
            $values[$field]=trim($_POST[$field]);
        }
        $case=$values['case_id'];
        if(preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$case)!==1){
            throw new RuntimeException('UC090_RECOVERY_CASE_INVALID',422);
        }
        $command=['action'=>$action,'case_id'=>$case];
        if($action!=='inspect'){
            if(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $values['request_id'])!==1
                ||preg_match('/^[a-f0-9]{64}$/D',$values['evidence_hash'])!==1
                ||preg_match('/^[1-9][0-9]{0,6}$/D',$values['evidence_size'])!==1
                ||(int)$values['evidence_size']>2097152
                ||strlen($values['review_statement'])<60){
                throw new RuntimeException('UC090_PROVIDER_PROOF_REQUIRED',422);
            }
            $command += [
                'request_id'=>$values['request_id'],
                'provider_ref'=>$values['provider_ref'],
                'evidence_ref'=>$values['evidence_ref'],
                'evidence_hash'=>$values['evidence_hash'],
                'evidence_size'=>(int)$values['evidence_size'],
                'review_statement'=>$values['review_statement'],
            ];
        }
        $binding=hash('sha256',json_encode([$actor,$command['case_id'],
            $command['request_id']??null,$command['provider_ref']??null,
            $command['evidence_ref']??null,$command['evidence_hash']??null,
            $command['evidence_size']??null,$command['review_statement']??null],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        if($action==='confirm'){
            $prior=$_SESSION['uc090_family_notification_recovery_preview']??null;
            if(!is_array($prior)||($prior['binding']??null)!==$binding
                ||!is_int($prior['at']??null)
                ||$prior['at']>time()||time()-$prior['at']>1800
                ||($_POST['confirmed']??null)!=='1'){
                throw new RuntimeException('UC090_RECOVERY_EXPLICIT_PREVIEW_REQUIRED',409);
            }
            $command['expected_fingerprint']=$prior['fingerprint'];
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('notification-recovery',$actor,$roles,$command);
        if(($result['case_id']??null)!==$case
            ||($result['financial_effect_authorized']??null)!==false
            ||($result['another_email_sent']??null)!==false){
            throw new RuntimeException('UC090_RECOVERY_ACK_INVALID',503);
        }
        if($action==='preview'){
            if(($result['status']??null)!=='SENDING_REVIEW_REQUIRED'
                ||($result['recovery_ready']??null)!==true
                ||!is_string($result['preview_fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['preview_fingerprint'])!==1){
                throw new RuntimeException('UC090_RECOVERY_PREVIEW_NOT_CERTIFIED',503);
            }
            $_SESSION['uc090_family_notification_recovery_preview']=[
                'binding'=>$binding,'fingerprint'=>$result['preview_fingerprint'],
                'at'=>time()];
        }
        if($action==='confirm'){
            if(($result['status']??null)!=='SENT'
                ||($result['provider_acceptance_reconciled']??null)!==true){
                throw new RuntimeException('UC090_RECOVERY_TERMINAL_NOT_CERTIFIED',503);
            }
            unset($_SESSION['uc090_family_notification_recovery_preview']);
        }
    }
}catch(Throwable $e){
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    $error='No es pot acreditar l’acceptació externa d’SMTP. No s’ha reenviat cap correu; consulteu el mateix esdeveniment abans de repetir.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(false) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<title>UC090 · Reconciliació de notificació familiar</title><?= $presenceTag ?></head><body><main>
<h1>Recuperar confirmació d'un correu incert (sense reenviar)</h1>
<p>Només es pot confirmar una acceptació SMTP independentment comprovada,
amb justificant privat preexistent i revisió humana. Cap acció envia correus,
crea saldo, inicia devolucions ni reencua l'intent.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<p>Estat: <strong><?= $esc($result['status']??'REVIEW_REQUIRED') ?></strong></p>
<p>Clau d'esdeveniment: <code><?= $esc($result['event_key']??'') ?></code></p>
<?php endif; ?>
<?php if($ready): ?>
<form action="uc090-recuperar-notificacio-familia.php" method="post">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>Cas del pagador <input name="case_id" maxlength="77" required value="<?= $esc($values['case_id']??'') ?>"></label></p>
<p><label>REQUEST_ID de la revisió <input name="request_id" maxlength="36" value="<?= $esc($values['request_id']??'') ?>"></label></p>
<p><label>Referència d'acceptació del proveïdor <input name="provider_ref" maxlength="120" value="<?= $esc($values['provider_ref']??'') ?>"></label></p>
<p><label>Referència privada del comprovant <input name="evidence_ref" maxlength="200" value="<?= $esc($values['evidence_ref']??'') ?>"></label></p>
<p><label>SHA-256 del comprovant <input name="evidence_hash" maxlength="64" value="<?= $esc($values['evidence_hash']??'') ?>"></label></p>
<p><label>Mida comprovant (bytes) <input name="evidence_size" maxlength="7" value="<?= $esc($values['evidence_size']??'') ?>"></label></p>
<p><label>Declaració de revisió externa (mínim 60 caràcters)
<textarea name="review_statement" maxlength="2000" rows="5" cols="90"><?= $esc($values['review_statement']??'') ?></textarea></label></p>
<button type="submit" name="action" value="inspect" formnovalidate>Consultar estat sense canvis</button>
<button type="submit" name="action" value="preview">Comprovar justificació de l'acceptació</button>
<?php if(($result['status']??null)==='SENDING_REVIEW_REQUIRED'
    &&($result['recovery_ready']??null)===true): ?>
<p><label><input type="checkbox" name="confirmed" value="1">
He verificat directament l'acceptació SMTP amb el proveïdor i la prova privada.
Confirmo que NO es reenviarà cap missatge.</label></p>
<button type="submit" name="action" value="confirm">Registrar acceptació sense reenviar</button>
<?php endif; ?>
</form><?php endif; ?>
<p><a href="uc090-contacte-notificacio-familia.php">Tornar al contacte verificat</a></p>
</main></body></html>
