<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$values=[];$result=null;$error=null;$ready=false;
try {
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || getenv('SIF_UC090_NOTIFICATION_RECONCILIATION_DEV_ENABLED')!=='1') {
        throw new RuntimeException('La recuperació de notificacions està desactivada.',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','POST'],true)) throw new RuntimeException('Mètode no disponible.',405);
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',(string)(getenv('SIF_UC090_NOTIFICATION_RECONCILIATION_SECRETARY_ROLES')?:'')))));
    if($allowed===[] || array_intersect($roles,$allowed)===[]) throw new RuntimeException('Permís de recuperació no concedit.',403);
    $csrf=$_SESSION['uc090_notification_recovery_csrf']??null;
    if(!is_string($csrf) || preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1) {
        $csrf=bin2hex(random_bytes(32));$_SESSION['uc090_notification_recovery_csrf']=$csrf;
    }
    $ready=true;
    if (($_SERVER['REQUEST_METHOD']??'')==='GET') {
        $bytes=random_bytes(16);$bytes[6]=chr((ord($bytes[6])&15)|64);$bytes[8]=chr((ord($bytes[8])&63)|128);
        $hex=bin2hex($bytes);
        $values['request_id']=substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
    }
    if(($_SERVER['REQUEST_METHOD']??'')==='POST') {
        if(!is_string($_POST['csrf']??null) || !hash_equals($csrf,$_POST['csrf'])) throw new RuntimeException('Sessió de formulari no vàlida.',403);
        $action=$_POST['action']??null;
        if(!in_array($action,['inspect','preview','confirm'],true)) throw new RuntimeException('Acció no vàlida.',422);
        $keys=['case_id','event_type','request_id','provider_ref','evidence_ref','evidence_hash','evidence_size'];
        foreach($keys as $key) {
            if(!is_string($_POST[$key]??null) || strlen($_POST[$key])>200) throw new RuntimeException('Camps de recuperació no vàlids.',422);
            $values[$key]=trim($_POST[$key]);
        }
        if(preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$values['case_id'])!==1
            || !in_array($values['event_type'],['CHOICE_REQUESTED','CHOICE_RECORDED','SETTLEMENT_VERIFIED'],true)) {
            throw new RuntimeException('Expedient o notificació no vàlids.',422);
        }
        $payload=['action'=>$action,'case_id'=>$values['case_id'],'event_type'=>$values['event_type']];
        if($action!=='inspect') {
            if(preg_match('/^[1-9][0-9]{0,7}$/D',$values['evidence_size'])!==1) throw new RuntimeException('Mida de comprovant no vàlida.',422);
            foreach(['request_id','provider_ref','evidence_ref','evidence_hash'] as $key) $payload[$key]=$values[$key];
            $payload['evidence_size']=(int)$values['evidence_size'];
        }
        $binding=hash('sha256',json_encode([$actor,$values],JSON_THROW_ON_ERROR));
        if($action==='confirm') {
            $prior=$_SESSION['uc090_notification_recovery_preview']??null;
            if(($_POST['confirmed']??null)!=='1' || !is_array($prior)
                || ($prior['binding']??null)!==$binding || !is_int($prior['at']??null)
                || $prior['at']>time() || time()-$prior['at']>1800) {
                throw new RuntimeException('Cal revisar una previsualització vigent amb els mateixos camps.',409);
            }
            $payload['expected_fingerprint']=$prior['fingerprint'];
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountNotificationClient.php';
        $result=(new SifInternalLateDiscountNotificationClient((string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')))->call($actor,$roles,$payload);
        if(($result['case_id']??null)!==$values['case_id'] || ($result['event_type']??null)!==$values['event_type']
            || ($result['sent_another_email']??null)!==false || ($result['financial_effect_authorized']??null)!==false) {
            throw new RuntimeException('Resposta de recuperació no verificada.',503);
        }
        if($action==='confirm' && (($result['status']??null)!=='SENT'
            || ($result['reconciled_from_provider_evidence']??null)!==true)) {
            throw new RuntimeException('El proveïdor no té una acceptació reconciliada confirmada.',503);
        }
        if($action==='preview' && ($result['recovery_ready']??null)===true) {
            if(!is_string($result['preview_fingerprint']??null) || preg_match('/^[a-f0-9]{64}$/D',$result['preview_fingerprint'])!==1) {
                throw new RuntimeException('Petjada de previsualització no vàlida.',503);
            }
            $_SESSION['uc090_notification_recovery_preview']=['binding'=>$binding,'fingerprint'=>$result['preview_fingerprint'],'at'=>time()];
        } else { unset($_SESSION['uc090_notification_recovery_preview']); }
    }
} catch(Throwable $e) {
    $status=(int)$e->getCode();http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    $error='No s’ha confirmat la recuperació. Conserveu el mateix REQUEST_ID i consulteu l’estat. No reenvieu el correu.';
}
$escape=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>UC-090 · Recuperació de notificacions</title><?= $presenceTag ?></head><body><main>
<h1>Conciliar una acceptació SMTP acreditada</h1>
<p>Aquesta operació no envia correus ni mou diners. Només confirma l’intent original quan un operador autoritzat ha comprovat l’acceptació en els registres del proveïdor. Una captura de la bústia o una resposta del client no substitueixen aquesta comprovació.</p>
<?php if($error!==null): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?><p role="status">Estat SIF: <strong><?= $escape($result['status']??'DESCONEGUT') ?></strong>. No s’ha enviat cap altre correu.</p><?php endif; ?>
<?php if($ready): ?>
<form method="post" action="uc090-recuperar-notificacio.php">
<input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
<p><label>Expedient <input name="case_id" required maxlength="100" value="<?= $escape($values['case_id']??'') ?>"></label></p>
<p><label>Notificació <select name="event_type"><?php foreach(['CHOICE_REQUESTED','CHOICE_RECORDED','SETTLEMENT_VERIFIED'] as $event): ?><option <?= ($values['event_type']??'')===$event?'selected':'' ?>><?= $escape($event) ?></option><?php endforeach; ?></select></label></p>
<p><label>REQUEST_ID original de recuperació (UUIDv4) <input name="request_id" maxlength="36" value="<?= $escape($values['request_id']??'') ?>"></label></p>
<p><label>Identificador d’acceptació del proveïdor <input name="provider_ref" maxlength="120" value="<?= $escape($values['provider_ref']??'') ?>"></label></p>
<p>Seleccioneu un comprovant ja custodiat al repositori privat de proves documentals; no introduïu cap URL pública.</p>
<p><label>Referència privada <input name="evidence_ref" maxlength="200" value="<?= $escape($values['evidence_ref']??'') ?>"></label></p>
<p><label>SHA-256 del comprovant <input name="evidence_hash" maxlength="64" value="<?= $escape($values['evidence_hash']??'') ?>"></label></p>
<p><label>Mida exacta en bytes <input name="evidence_size" inputmode="numeric" maxlength="8" value="<?= $escape($values['evidence_size']??'') ?>"></label></p>
<button name="action" value="inspect">Consultar l’estat sense modificar-lo</button>
<button name="action" value="preview">Revisar la prova i previsualitzar</button>
<?php if(is_array($result) && ($result['recovery_ready']??null)===true): ?>
<p><label><input type="checkbox" name="confirmed" value="1"> He verificat independentment que el proveïdor va acceptar aquest intent, amb el destinatari i la referència corresponents.</label></p>
<button name="action" value="confirm">Confirmar la reconciliació, sense reenviar</button>
<?php endif; ?>
</form><?php endif; ?>
</main></body></html>
