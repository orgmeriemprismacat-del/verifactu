<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$values=[];$ready=false;
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1'
        || getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED')!=='1'
        || getenv('SIF_UC090_FAMILY_FISCAL_EXECUTE_DEV_ENABLED')!=='1') {
        throw new RuntimeException('disabled',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('method',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_FISCAL_EXECUTE_SECRETARY_ROLES')?:'')))));
    if($allowed===[] || array_intersect($roles,$allowed)===[]) {
        throw new RuntimeException('role',403);
    }
    $csrf=$_SESSION['uc090_family_issue_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));$_SESSION['uc090_family_issue_csrf']=$csrf;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){
            throw new RuntimeException('csrf',403);
        }
        $action=$_POST['action']??null;
        if(!in_array($action,['preview','confirm','status'],true)){
            throw new RuntimeException('action',422);
        }
        $keys=['action','csrf','intake_request_id','approval_id','id_insc','uuid_payment',
            'invoice_uuid','classification_event_uuid','correction_json'];
        if($action==='confirm')$keys[]='confirmed';
        $actual=array_keys($_POST);sort($keys,SORT_STRING);sort($actual,SORT_STRING);
        if($keys!==$actual)throw new RuntimeException('unexpected',422);
        foreach(['intake_request_id','approval_id','id_insc','uuid_payment',
                 'invoice_uuid','classification_event_uuid'] as $key){
            if(!is_string($_POST[$key]??null)||strlen($_POST[$key])>100){
                throw new RuntimeException('scope',422);
            }
            $values[$key]=trim($_POST[$key]);
        }
        foreach(['intake_request_id','uuid_payment','invoice_uuid'] as $key){
            if(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $values[$key])!==1)throw new RuntimeException('uuid',422);
        }
        if(preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$values['approval_id'])!==1
            ||preg_match('/^[1-9][0-9]{0,9}$/D',$values['id_insc'])!==1
            ||(int)$values['id_insc']>2147483647){
            throw new RuntimeException('case',422);
        }
        $p=['action'=>$action,'intake_request_id'=>$values['intake_request_id'],
            'approval_id'=>$values['approval_id'],'id_insc'=>(int)$values['id_insc'],
            'uuid_payment'=>$values['uuid_payment'],'invoice_uuid'=>$values['invoice_uuid']];
        $sourceHash=null;
        if($action!=='status'){
            if(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $values['classification_event_uuid'])!==1){
                throw new RuntimeException('decision',422);
            }
            $raw=$_POST['correction_json']??null;
            if(!is_string($raw)||strlen($raw)>24576){
                throw new RuntimeException('correction',422);
            }
            $values['correction_json']=$raw;
            $correction=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
            if(!is_array($correction)||$correction===[]||array_is_list($correction)){
                throw new RuntimeException('correction_object',422);
            }
            $p['classification_event_uuid']=$values['classification_event_uuid'];
            $p['correction']=$correction;
            $source=$p;unset($source['action']);
            $sourceHash=hash('sha256',json_encode([$actor,$source],
                JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
            if($action==='confirm'){
                $prior=$_SESSION['uc090_family_issue_preview']??null;
                if(($_POST['confirmed']??null)!=='1'||!is_array($prior)
                    ||($prior['source_hash']??null)!==$sourceHash
                    ||!is_int($prior['at']??null)||$prior['at']>time()
                    ||time()-$prior['at']>1800){
                    throw new RuntimeException('displayed_preview_required',409);
                }
                $p['expected_fingerprint']=$prior['fingerprint'];
                $p['expected_binding_fingerprint']=$prior['binding'];
            }
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('fiscal',$actor,$roles,$p);
        if(($result['financial_effect_authorized']??null)!==false
            ||($result['case_id']??null)!==$values['approval_id']
            ||($result['invoice_uuid']??null)!==$values['invoice_uuid']){
            throw new RuntimeException('mismatched_fiscal_ack',503);
        }
        if($action==='preview'){
            if(($result['status']??null)!=='FAMILY_FISCAL_PREVIEW'
                ||!is_string($result['fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['fingerprint'])!==1
                ||!is_string($result['uc090_binding_fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['uc090_binding_fingerprint'])!==1
                ||!is_int($result['approved_reduction_cents']??null)
                ||$result['approved_reduction_cents']<1){
                throw new RuntimeException('uncertified_fiscal_preview',503);
            }
            $_SESSION['uc090_family_issue_preview']=[
                'source_hash'=>$sourceHash,'fingerprint'=>$result['fingerprint'],
                'binding'=>$result['uc090_binding_fingerprint'],'at'=>time()];
        }else{
            if(!in_array($result['status']??null,['FISCAL_NOT_RECORDED','FISCAL_CORRECTION_RECORDED'],true)){
                throw new RuntimeException('fiscal_status_unavailable',503);
            }
            if($action==='confirm' && $result['status']!=='FISCAL_CORRECTION_RECORDED'){
                throw new RuntimeException('fiscal_confirm_not_recorded',503);
            }
            unset($_SESSION['uc090_family_issue_preview']);
        }
    }
}catch(Throwable $e){
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    $error='La rectificativa de la família no s’ha pogut confirmar. No repetiu l’emissió sense consultar primer el mateix expedient i factura.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $c):string=>($c<0?'-':'').intdiv(abs($c),100).','.
    str_pad((string)(abs($c)%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Rectificatives de la família</title><?= $presenceTag ?></head><body><main>
<h1>Rectificació fiscal per factura de la família UC-090</h1>
<p>Cada factura original amb reducció ha de tenir una decisió humana UC-074
independent. El SIF reutilitza exclusivament l’emissor UC-005, contrasta
l’efecte fiscal amb el repartiment immutable i recupera cada rectificativa
mitjançant el seu registre canònic. Si una factura s’ha emès i la següent falla,
la família es manté parcial i <strong>no s’habilita cap devolució ni saldo</strong>.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'REVISIÓ') ?></h2>
<p>Factura: <code><?= $esc($result['invoice_uuid']??'') ?></code></p>
<?php if(isset($result['approved_reduction_cents'])): ?>
<p>Reducció fiscal aprovada: <?= $esc($money((int)$result['approved_reduction_cents'])) ?></p><?php endif; ?>
<?php if(isset($result['fiscal_effect_cents'])): ?>
<p>Efecte fiscal confirmat: <?= $esc($money((int)$result['fiscal_effect_cents'])) ?></p><?php endif; ?>
<?php if(isset($result['rectification_uuid'])): ?>
<p>Rectificativa UC-005: <code><?= $esc($result['rectification_uuid']) ?></code></p><?php endif; ?>
<?php if(isset($result['family_invoice_required'])): ?>
<p>Rectificatives confirmades: <strong><?= $esc($result['family_invoice_completed']) ?>
de <?= $esc($result['family_invoice_required']) ?></strong>.
Estat: <?= $esc($result['family_status']) ?>.</p><?php endif; ?>
<?php if(($result['all_fiscal_corrections_recorded']??false)===true): ?>
<p>Totes les rectificatives de la família consten registrades. La reconciliació
econòmica i el consentiment dels pagadors continuen sent independents.</p>
<?php endif; ?>
<?php endif; ?>
<?php if($ready): ?>
<form method="post" action="uc090-rectificatives-familia.php">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>UUID sol·licitud <input name="intake_request_id" maxlength="36" required value="<?= $esc($values['intake_request_id']??'') ?>"></label></p>
<p><label>ID concessió <input name="approval_id" maxlength="100" required value="<?= $esc($values['approval_id']??'') ?>"></label></p>
<p><label>ID matrícula <input name="id_insc" maxlength="10" required value="<?= $esc($values['id_insc']??'') ?>"></label></p>
<p><label>UUID cobrament d’origen <input name="uuid_payment" maxlength="36" required value="<?= $esc($values['uuid_payment']??'') ?>"></label></p>
<p><label>UUID F1 a rectificar <input name="invoice_uuid" maxlength="36" required value="<?= $esc($values['invoice_uuid']??'') ?>"></label></p>
<p><label>UUID decisió fiscal UC-074 de la factura <input name="classification_event_uuid" maxlength="36" value="<?= $esc($values['classification_event_uuid']??'') ?>"></label></p>
<p><label>JSON exacte de correcció aprovat en UC-074
<textarea name="correction_json" rows="10" cols="95" maxlength="24576"><?= $esc($values['correction_json']??'') ?></textarea></label></p>
<button name="action" value="preview">Previsualitzar i contrastar UC-074</button>
<button name="action" value="status" formnovalidate>Consultar ACK canònic d’aquesta factura</button>
<?php if(($result['status']??null)==='FAMILY_FISCAL_PREVIEW'): ?>
<p><label><input type="checkbox" name="confirmed" value="1">
He revisat els imports d’aquesta factura i autoritzo la rectificativa UC-005
mostrada. No autoritzo cap moviment econòmic.</label></p>
<button name="action" value="confirm">Emetre la rectificativa confirmada</button>
<?php endif; ?>
</form><?php endif; ?>
<p>Una factura d’una fracció no és el preu contractual complet. La part no
facturada es descompta de l’obligació comercial però no s’inventa com a
rectificativa F1. La política fiscal especial resta pendent de revisió humana.</p>
<?php if (getenv('SIF_UC090_FAMILY_PAYER_REVIEW_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-revisio-pagadors-familia.php">Revisar titulars dels cobraments i superàvits candidats després de totes les rectificatives</a> (no crea crèdits ni devolucions).</p>
<?php endif; ?>
<p><a href="uc090-repartiment-fiscal.php">Tornar al repartiment fiscal aprovat</a></p>
</main></body></html>
