<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$values=[];$ready=false;
try {
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_FAMILY_PAYER_REVIEW_DEV_ENABLED')!=='1'){
        throw new RuntimeException('disabled',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('method',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_PAYER_REVIEW_SECRETARY_ROLES')?:'')))));
    if($allowed===[]||array_intersect($roles,$allowed)===[])throw new RuntimeException('role',403);
    $csrf=$_SESSION['uc090_family_payer_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));$_SESSION['uc090_family_payer_csrf']=$csrf;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        $expected=['csrf','intake_request_id','approval_id','id_insc','uuid_payment'];
        $actual=array_keys($_POST);sort($expected,SORT_STRING);sort($actual,SORT_STRING);
        if($expected!==$actual||!is_string($_POST['csrf']??null)
            ||!hash_equals($csrf,$_POST['csrf']))throw new RuntimeException('csrf_or_fields',403);
        foreach(['intake_request_id','approval_id','id_insc','uuid_payment'] as $key){
            if(!is_string($_POST[$key]??null)||strlen($_POST[$key])>100)throw new RuntimeException('scope',422);
            $values[$key]=trim($_POST[$key]);
        }
        foreach(['intake_request_id','uuid_payment'] as $key)if(
            preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $values[$key])!==1)throw new RuntimeException('uuid',422);
        if(preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$values['approval_id'])!==1
            ||preg_match('/^[1-9][0-9]{0,9}$/D',$values['id_insc'])!==1
            ||(int)$values['id_insc']>2147483647)throw new RuntimeException('scope_invalid',422);
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('payer-review',$actor,$roles,[
            'intake_request_id'=>$values['intake_request_id'],
            'approval_id'=>$values['approval_id'],'id_insc'=>(int)$values['id_insc'],
            'uuid_payment'=>$values['uuid_payment'],
        ]);
        if(($result['case_id']??null)!==$values['approval_id']
            ||($result['family_fiscal_complete']??null)!==true
            ||($result['customer_consent_verified']??null)!==false
            ||($result['financial_effect_authorized']??null)!==false){
            throw new RuntimeException('payer_not_certified',503);
        }
    }
}catch(Throwable $e){
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    $error='No es pot verificar la titularitat i el superàvit de tots els cobraments. Cal revisar les fonts i els lots, sense iniciar cap devolució ni saldo.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $c):string=>($c<0?'-':'').intdiv(abs($c),100).','.
    str_pad((string)(abs($c)%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Revisió de pagadors de la família</title><?= $presenceTag ?></head><body><main>
<h1>Conservació dels fons i identificació del pagador legítim</h1>
<p>Aquest informe rellegeix les rectificatives UC-005, els lots econòmics
confirmats i l’evidència externa de titularitat de cada cobrament compartit.
Una declaració de PAYER comercial no acredita per si sola qui ha pagat ni
autoritza repartir superàvits. Els casos amb consum, transferències, reversions,
comptes diferents o fonts incompletes s’han de conciliar abans de continuar.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'REVISIÓ') ?></h2>
<p>Reducció comercial aprovada: <?= $esc($money((int)($result['approved_reduction_cents']??0))) ?>.</p>
<p>Reducció fiscal en factures emeses: <?= $esc($money((int)($result['fiscal_reduction_cents']??0))) ?>.</p>
<p>Part no facturada: <?= $esc($money((int)($result['unbilled_reduction_cents']??0))) ?>.</p>
<p>Deute candidat: <?= isset($result['remaining_debt_cents'])
    ? $esc($money((int)$result['remaining_debt_cents'])) : 'pendent de conciliació' ?>.</p>
<p>Deute de la part contractual encara no facturada:
<?= $esc($money((int)($result['unbilled_remaining_debt_cents']??0))) ?>.</p>
<p>Deute contractual total candidat (sense compensar superàvits d'altres pagadors):
<?= isset($result['total_contract_remaining_debt_cents'])
    ? $esc($money((int)$result['total_contract_remaining_debt_cents']))
    : 'pendent de conciliació' ?>.</p>
<p>Superàvit candidat, sense autorització econòmica:
<?= $esc($money((int)($result['candidate_surplus_cents']??0))) ?>.</p>
<p>Superàvit de línies amb diversos pagadors que exigeix assignació humana:
<?= $esc($money((int)($result['unallocated_shared_surplus_cents']??0))) ?>.</p>
<?php if(is_array($result['by_payer']??null)): ?>
<table><thead><tr><th>Pagador verificat (identificador pseudonimitzat)</th>
<th>Superàvit candidat</th><th>Deute candidat</th><th>Estat</th></tr></thead><tbody>
<?php foreach($result['by_payer'] as $key=>$person): ?>
<tr><td><code><?= $esc($key) ?></code></td>
<td><?= $esc($money((int)($person['candidate_surplus_cents']??0))) ?></td>
<td><?= $esc($money((int)($person['remaining_debt_cents']??0))) ?></td>
<td><?= $esc($person['status']??'REVIEW_REQUIRED') ?></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?>
<p>Petjada de conciliació: <code><?= $esc($result['source_fingerprint']??'') ?></code>.</p>
<?php endif; ?>
<?php if($ready): ?>
<form action="uc090-revisio-pagadors-familia.php" method="post">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>UUID sol·licitud UC090 <input name="intake_request_id" maxlength="36" required value="<?= $esc($values['intake_request_id']??'') ?>"></label></p>
<p><label>ID concessió <input name="approval_id" maxlength="100" required value="<?= $esc($values['approval_id']??'') ?>"></label></p>
<p><label>ID matrícula <input name="id_insc" maxlength="10" required value="<?= $esc($values['id_insc']??'') ?>"></label></p>
<p><label>UUID CHARGE d’origen <input name="uuid_payment" maxlength="36" required value="<?= $esc($values['uuid_payment']??'') ?>"></label></p>
<button type="submit">Consultar els fons i els pagadors verificats</button>
</form><?php endif; ?>
<p>Aquest informe és de revisió. No permet escollir per un pagador, generar
crèdit ni registrar un REFUND. Les opcions econòmiques requereixen prova de
representació, consentiment i un executor canònic independent.</p>
<?php if (getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-repartiment-pagadors.php">Custodiar el repartiment explícit dels lots de fons per cada pagador original</a> (només candidat, no és un consentiment ni registra diners).</p>
<?php endif; ?>
<p><a href="uc090-rectificatives-familia.php">Tornar a les rectificatives familiars</a></p>
</main></body></html>
