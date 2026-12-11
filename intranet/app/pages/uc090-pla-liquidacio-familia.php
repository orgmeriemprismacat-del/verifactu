<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$ready=false;$case='';
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED')!=='1') {
        throw new RuntimeException('UC090_SETTLEMENT_PREVIEW_DISABLED',503);
    }
    if (!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)) {
        throw new RuntimeException('UC090_METHOD_INVALID',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_SECRETARY_ROLES')?:'')))));
    if ($allowed===[] || array_intersect($roles,$allowed)===[] || in_array('EXTERNAL_CAMPUS',$roles,true)) {
        throw new RuntimeException('UC090_ROLE_DENIED',403);
    }
    $csrf=$_SESSION['uc090_family_settlement_preview_csrf']??null;
    if (!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1) {
        $csrf=bin2hex(random_bytes(32));
        $_SESSION['uc090_family_settlement_preview_csrf']=$csrf;
    }
    $ready=true;
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        $expected=['case_id','csrf'];$actual=array_keys($_POST);
        sort($expected,SORT_STRING);sort($actual,SORT_STRING);
        if ($actual!==$expected || !is_string($_POST['csrf']??null)
            || !hash_equals($csrf,$_POST['csrf'])) {
            throw new RuntimeException('UC090_CSRF_OR_FIELDS_INVALID',403);
        }
        $case=$_POST['case_id']??null;
        if (!is_string($case)||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$case)!==1) {
            throw new RuntimeException('UC090_CASE_INVALID',422);
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('settlement-preview',$actor,$roles,['action'=>'preview','case_id'=>$case]);
        if (($result['status']??null)!=='FAMILY_EXACT_MONEY_PLAN_PENDING_EXECUTION'
            || ($result['case_id']??null)!==$case
            || ($result['financial_effect_authorized']??null)!==false
            || ($result['bank_refund_confirmed']??null)!==false
            || ($result['payer_consent_verified']??null)!==true
            || !is_int($result['amount_cents']??null)
            || ($result['amount_cents']??0)<1
            || !is_array($result['plan']['invoices']??null)
            || !array_is_list($result['plan']['invoices'])
            || !is_string($result['plan_hash']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$result['plan_hash'])!==1) {
            throw new RuntimeException('UC090_PREVIEW_ACK_NOT_CERTIFIED',503);
        }
        $sum=0;
        foreach($result['plan']['invoices'] as $invoice) {
            if (!is_array($invoice) || !is_int($invoice['amount_cents']??null)
                || $invoice['amount_cents']<1 || !is_array($invoice['lots']??null)) {
                throw new RuntimeException('UC090_INVALID_INVOICE_PART',503);
            }
            $sum+=$invoice['amount_cents'];
        }
        if ($sum!==$result['amount_cents'])throw new RuntimeException('UC090_UNBALANCED_PREVIEW',503);
    }
} catch(Throwable $errorSource) {
    $status=(int)$errorSource->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    $error='No s’ha pogut verificar la liquidació per titular. Consulteu el cas original; aquesta pantalla no genera ni mou diners.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $c):string=>intdiv($c,100).','.str_pad((string)($c%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Pla monetari familiar per pagador</title><?= $presenceTag ?></head><body><main>
<h1>Revisió del pla monetari per pagador original</h1>
<p>La previsualització exigeix una tria privada i la verificació dels cobraments,
lots reservats i totes les correccions fiscals. <strong>No autoritza executar
cap devolució ni saldo</strong>.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'PENDENT') ?></h2>
<p>Opció escollida pel titular: <?= $esc($result['choice']??'') ?></p>
<p>Import candidat: <?= $esc($money($result['amount_cents'])) ?></p>
<p>Hash immutable: <code><?= $esc($result['plan_hash']) ?></code></p>
<table><thead><tr><th>F1 original</th><th>Import</th><th>Lots exactes</th></tr></thead><tbody>
<?php foreach($result['plan']['invoices'] as $invoice): ?>
<tr><td><code><?= $esc($invoice['invoice_uuid']??'') ?></code></td>
<td><?= $esc($money($invoice['amount_cents'])) ?></td>
<td><ul><?php foreach($invoice['lots'] as $lot): ?>
<li><code><?= $esc($lot['uuid_movement']??'') ?></code>:
<?= $esc((string)($lot['return_cents']??'')) ?> cèntims</li>
<?php endforeach; ?></ul></td></tr>
<?php endforeach; ?></tbody></table>
<p>Consentiment verificat. L'executor econòmic i el certificat terminal
continuen pendents.</p>
<?php endif; ?>
<?php if($ready): ?><form action="uc090-pla-liquidacio-familia.php" method="post">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>Identificador immutable del cas del pagador
<input name="case_id" maxlength="77" required value="<?= $esc($case) ?>"></label></p>
<button type="submit">Verificar factures i lots (només lectura)</button>
</form><?php endif; ?>
<p><a href="uc090-liquidacio-saldo-familia.php">Registrar saldo familiar escollit pel pagador (només CREDIT_BALANCE)</a></p>
<p><a href="uc090-liquidacio-devolucio-familia.php">Registrar REFUND familiar ja confirmat pel banc (sense ordenar cap transferència)</a></p>
<p><a href="uc090-contacte-notificacio-familia.php">Revisar contacte i prova privada per notificacions</a></p>
<p><a href="uc090-repartiment-pagadors.php">Tornar al repartiment</a></p>
</main></body></html>
