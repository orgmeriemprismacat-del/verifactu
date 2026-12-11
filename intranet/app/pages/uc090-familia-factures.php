<?php

declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$ready=false;$values=[];$result=null;$error=null;
try{
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)||getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1')throw new RuntimeException('disabled',503);
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true))throw new RuntimeException('method',405);
    require dirname(__DIR__).'/inc/comprovarSessio.php';require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',(string)(getenv('SIF_UC090_FAMILY_SCOPE_SECRETARY_ROLES')?:'')))));
    if($allowed===[]||array_intersect($roles,$allowed)===[])throw new RuntimeException('role',403);
    $csrf=$_SESSION['uc090_family_scope_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){$csrf=bin2hex(random_bytes(32));$_SESSION['uc090_family_scope_csrf']=$csrf;}
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new RuntimeException('csrf',403);
        $action=$_POST['action']??null;
        if(!in_array($action,['preview','capture','status'],true))throw new RuntimeException('action',422);
        foreach(['intake_request_id','id_insc','uuid_payment'] as $key){
            if(!is_string($_POST[$key]??null)||strlen($_POST[$key])>36)throw new RuntimeException('scope',422);
            $values[$key]=trim($_POST[$key]);
        }
        foreach(['intake_request_id','uuid_payment'] as $key)if(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$values[$key])!==1)throw new RuntimeException('uuid',422);
        if(preg_match('/^[1-9][0-9]{0,9}$/D',$values['id_insc'])!==1||(int)$values['id_insc']>2147483647)throw new RuntimeException('enrollment',422);
        $binding=hash('sha256',json_encode([$actor,$values],JSON_THROW_ON_ERROR));
        $p=['action'=>$action,'intake_request_id'=>$values['intake_request_id'],'id_insc'=>(int)$values['id_insc'],'uuid_payment'=>$values['uuid_payment']];
        if($action==='capture'){
            $prior=$_SESSION['uc090_family_scope_preview']??null;
            if(($_POST['confirmed']??null)!=='1'||!is_array($prior)||($prior['binding']??null)!==$binding
                ||!is_int($prior['at']??null)||$prior['at']>time()||time()-$prior['at']>1800)throw new RuntimeException('preview',409);
            $p['expected_quote_hash']=$prior['fingerprint'];
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient((string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),(string)(getenv('SIF_INTERNAL_API_SECRET')?:'')))->call('scope',$actor,$roles,$p);
        if(($result['request_id']??null)!==$values['intake_request_id']||($result['id_insc']??null)!==(int)$values['id_insc']
            ||!is_int($result['before_net_cents']??null)||$result['before_net_cents']<1
            ||($result['commercial_approval_granted']??null)!==false||($result['fiscal_effect_authorized']??null)!==false||($result['financial_effect_authorized']??null)!==false
            ||!is_string($result['original_quote_hash']??null)||preg_match('/^[a-f0-9]{64}$/D',$result['original_quote_hash'])!==1)throw new RuntimeException('ack',503);
        if($action==='preview'){
            if(($result['status']??null)!=='FAMILY_CONTRACT_PREVIEW')throw new RuntimeException('preview ack',503);
            $_SESSION['uc090_family_scope_preview']=['binding'=>$binding,'fingerprint'=>$result['original_quote_hash'],'at'=>time()];
        }else{
            if(($result['status']??null)!=='FAMILY_CONTRACT_CAPTURED')throw new RuntimeException('capture ack',503);
            unset($_SESSION['uc090_family_scope_preview']);
        }
    }
}catch(Throwable $e){$status=(int)$e->getCode();http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);$error='La font del contracte no s’ha pogut verificar. Manteniu la mateixa sol·licitud i consulteu-ne l’estat; no s’ha autoritzat cap correcció ni moviment de diners.';}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $v):string=>intdiv($v,100).','.str_pad((string)($v%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>UC-090 · Contracte i família de factures</title><?= $presenceTag ?></head><body><main>
<h1>Revisar el contracte complet, no l’import d’un rebut</h1>
<p>La mateixa matrícula pot tenir diverses factures i compartir-les amb altres participants. El SIF obté el preu complet dels contractes comercials congelats i comprova la materialització de totes les línies. Aquesta captura no concedeix encara el descompte ni escull les factures que s’han de rectificar.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'REVISIÓ') ?></h2>
<p>Preu contractual complet: <strong><?= $esc($money($result['before_net_cents'])) ?></strong>.</p>
<p>Cobertura fiscal atribuïda a aquesta matrícula: <?= $esc($money((int)($result['covered_net_cents']??0))) ?>; part encara no facturada: <?= $esc($money((int)($result['unbilled_net_cents']??0))) ?>.</p>
<p>Nombre de factures originals: <?= $esc($result['invoice_count']??'') ?>. Petjada: <code><?= $esc($result['original_quote_hash']) ?></code>.</p>
<?php if(is_array($result['invoices']??null)): ?><table><thead><tr><th>Factura</th><th>Import atribuït a la matrícula</th></tr></thead><tbody><?php foreach($result['invoices'] as $invoice): ?><tr><td><?= $esc($invoice['invoice_uuid']??'') ?></td><td><?= $esc($money((int)($invoice['attributed_net_cents']??0))) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
<?php endif; ?>
<?php if($ready): ?><form method="post" action="uc090-familia-factures.php">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>UUID de sol·licitud UC090 <input name="intake_request_id" maxlength="36" required value="<?= $esc($values['intake_request_id']??'') ?>"></label></p>
<p><label>ID de matrícula <input name="id_insc" maxlength="10" inputmode="numeric" required value="<?= $esc($values['id_insc']??'') ?>"></label></p>
<p><label>UUID del cobrament d’origen de la sol·licitud <input name="uuid_payment" maxlength="36" required value="<?= $esc($values['uuid_payment']??'') ?>"></label></p>
<button name="action" value="preview">Comprovar tota la família contractual</button>
<button name="action" value="status">Consultar una captura existent</button>
<?php if(is_array($result)&&($result['status']??null)==='FAMILY_CONTRACT_PREVIEW'): ?>
<p><label><input type="checkbox" name="confirmed" value="1"> He revisat el contracte i la cobertura mostrats. Autoritzo custodiar aquesta font per a la revisió comercial posterior.</label></p>
<button name="action" value="capture">Capturar la font contractual immutable</button>
<?php endif; ?></form><?php endif; ?>
<p>El preu final, l’elegibilitat i els justificants continuen sotmesos als permisos comercials; cada correcció fiscal exigeix una classificació humana UC074. Una part no facturada o un deute pendent no són diners a retornar.</p>
<?php if (getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-repartiment-fiscal.php">Aprovar el repartiment fiscal per línia i part no facturada</a> (permís propi, no emet factures).</p>
<?php endif; ?>
<?php if (getenv('SIF_UC090_FAMILY_FISCAL_EXECUTE_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-rectificatives-familia.php">Executar i recuperar rectificatives de tota la família via UC-074/UC-005</a> (permís fiscal independent, no mou diners).</p>
<?php endif; ?>
<p><a href="uc090-aprovar-descompte.php">Tornar a la concessió comercial</a></p>
</main></body></html>
