<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$values=[];$ready=false;
try{
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED')!=='1'){
        throw new RuntimeException('disabled',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('method',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_SECRETARY_ROLES')?:'')))));
    if($allowed===[]||array_intersect($roles,$allowed)===[]){
        throw new RuntimeException('role',403);
    }
    $csrf=$_SESSION['uc090_family_owner_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));$_SESSION['uc090_family_owner_csrf']=$csrf;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){
            throw new RuntimeException('csrf',403);
        }
        $action=$_POST['action']??null;
        if(!in_array($action,['preview','capture','status','payer-preview'],true)){
            throw new RuntimeException('action',422);
        }
        // Textarea is always submitted, including on status: ignore its
        // contents for read-only recovery; never pass a new allocation.
        $keys=['action','csrf','intake_request_id','approval_id','id_insc',
            'uuid_payment','assignments_json','payer_party_key'];
        if($action==='capture')$keys[]='confirmed';
        $actual=array_keys($_POST);sort($keys,SORT_STRING);sort($actual,SORT_STRING);
        if($keys!==$actual)throw new RuntimeException('unexpected_fields',422);
        foreach(['intake_request_id','approval_id','id_insc','uuid_payment'] as $key){
            if(!is_string($_POST[$key]??null)||strlen($_POST[$key])>100){
                throw new RuntimeException('identity',422);
            }
            $values[$key]=trim($_POST[$key]);
        }
        foreach(['intake_request_id','uuid_payment'] as $key){
            if(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $values[$key])!==1)throw new RuntimeException('uuid',422);
        }
        if(preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$values['approval_id'])!==1
            ||preg_match('/^[1-9][0-9]{0,9}$/D',$values['id_insc'])!==1
            ||(int)$values['id_insc']>2147483647){
            throw new RuntimeException('scope',422);
        }
        $p=['action'=>$action,'intake_request_id'=>$values['intake_request_id'],
            'approval_id'=>$values['approval_id'],'id_insc'=>(int)$values['id_insc'],
            'uuid_payment'=>$values['uuid_payment']];
        $candidatePayer=$_POST['payer_party_key']??null;
        if(!is_string($candidatePayer)||strlen($candidatePayer)>81){
            throw new RuntimeException('payer_shape',422);
        }
        $values['payer_party_key']=trim($candidatePayer);
        if($action==='payer-preview'){
            if(preg_match('/^verified-receipt-[a-f0-9]{64}$/D',
                $values['payer_party_key'])!==1){
                throw new RuntimeException('verified_payer_required',422);
            }
            $p['payer_party_key']=$values['payer_party_key'];
        }
        if(in_array($action,['preview','capture'],true)){
            $json=$_POST['assignments_json']??null;
            if(!is_string($json)||strlen($json)>55000)throw new RuntimeException('json',422);
            $values['assignments_json']=$json;
            $rows=json_decode($json,true,24,JSON_THROW_ON_ERROR);
            if(!is_array($rows)||!array_is_list($rows)||count($rows)>300){
                throw new RuntimeException('not_list',422);
            }
            foreach($rows as $row){
                if(!is_array($row)||array_keys($row)!==['uuid_movement','return_cents']
                    ||!is_string($row['uuid_movement']??null)
                    ||!is_int($row['return_cents']??null)){
                    throw new RuntimeException('invalid_lot',422);
                }
            }
            $p['assignments']=$rows;
        }
        $binding=hash('sha256',json_encode([$actor,$p['intake_request_id'],
            $p['approval_id'],$p['id_insc'],$p['uuid_payment'],$p['assignments']??null],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        if($action==='capture'){
            $prior=$_SESSION['uc090_family_owner_preview']??null;
            if(($_POST['confirmed']??null)!=='1'||!is_array($prior)
                ||($prior['binding']??null)!==$binding
                ||!is_int($prior['at']??null)||$prior['at']>time()
                ||time()-$prior['at']>1800){
                throw new RuntimeException('preview_required',409);
            }
            $p['expected_allocation_fingerprint']=$prior['fingerprint'];
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('payer-allocation',$actor,$roles,$p);
        if(($result['case_id']??null)!==$values['approval_id']
            && ($result['status']??null)!=='FAMILY_PAYER_ALLOCATION_NOT_RECORDED'
            ||($result['financial_effect_authorized']??null)!==false){
            throw new RuntimeException('ack_mismatch',503);
        }
        if($action==='payer-preview'){
            if(($result['status']??null)!=='FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED'
                ||($result['payer_party_key']??null)!==$values['payer_party_key']
                ||($result['payer_identity_authenticated']??null)!==false
                ||($result['current_bank_owner_reverified']??null)!==false
                ||($result['payer_consent_verified']??null)!==false
                ||($result['owner_legal_review_confirmed']??null)!==false
                ||($result['settlement_ready']??null)!==false
                ||($result['financial_effect_authorized']??null)!==false
                ||!is_int($result['candidate_cents']??null)
                ||$result['candidate_cents']<1
                ||!is_array($result['selected_fund_lots']??null)
                ||!array_is_list($result['selected_fund_lots'])
                ||$result['selected_fund_lots']===[]){
                throw new RuntimeException('payer_preview_uncertified',503);
            }
        }elseif($action==='preview'){
            if(($result['status']??null)!=='FAMILY_PAYER_ALLOCATION_PREVIEW'
                ||!is_string($result['allocation_fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['allocation_fingerprint'])!==1){
                throw new RuntimeException('preview_uncertified',503);
            }
            $_SESSION['uc090_family_owner_preview']=[
                'binding'=>$binding,'fingerprint'=>$result['allocation_fingerprint'],'at'=>time()];
        }elseif($action==='capture'){
            if(($result['status']??null)!=='FAMILY_OWNER_ALLOCATION_CAPTURED_REVIEW_REQUIRED'
                ||($result['payer_consent_verified']??null)!==false){
                throw new RuntimeException('capture_uncertified',503);
            }
            unset($_SESSION['uc090_family_owner_preview']);
        }
    }
}catch(Throwable $e){
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    $error='No s’ha pogut custodiar el repartiment per pagador. Consulteu el mateix REQUEST_ID abans de repetir, sense executar devolucions.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $v):string=>($v<0?'-':'').intdiv(abs($v),100).','.
    str_pad((string)(abs($v)%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Custòdia dels lots de cada pagador</title><?= $presenceTag ?></head><body><main>
<h1>Repartiment revisat dels lots per pagador original</h1>
<p>Aquesta captura exigeix que cada lot hagi superat la verificació
de titularitat bancària/comptable i que totes les rectificatives UC-005
constin confirmades. <strong>Indiqueu explícitament quants cèntims</strong>
s’assignen a cada moviment original. No s’imputa automàticament entre
dues persones, empreses o matrícules.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'REVISIÓ') ?></h2>
<p>Petjada del repartiment: <code><?= $esc($result['allocation_fingerprint']??'') ?></code></p>
<p>Total candidat: <?= $esc($money((int)($result['total_candidate_surplus_cents']??0))) ?></p>
<?php if(($result['status']??null)==='FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED'): ?>
<p>Import candidat d'aquest únic pagador: <?= $esc($money((int)$result['candidate_cents'])) ?></p>
<p>Petjada de la selecció individual: <code><?= $esc($result['payer_slice_fingerprint']??'') ?></code></p>
<p><strong>Només lectura.</strong> Titular del rebut verificat en la captura, però manca
comprovació bancària actual, legitimació/mandat vigent i consentiment del pagador.
Aquests lots NO es poden enviar a una devolució o saldo.</p>
<table><thead><tr><th>Moviment original</th><th>Línia fiscal</th><th>Cèntims candidats</th></tr></thead><tbody>
<?php foreach($result['selected_fund_lots'] as $lot): ?>
<tr><td><code><?= $esc($lot['uuid_movement']??'') ?></code></td>
<td><code><?= $esc($lot['line_ref']??'') ?></code></td>
<td><?= $esc((string)($lot['return_cents']??'')) ?></td></tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
<?php if(is_array($result['by_payer_candidate_cents']??null)): ?>
<table><thead><tr><th>Pagador (identificador opac)</th><th>Import candidat</th></tr></thead><tbody>
<?php foreach($result['by_payer_candidate_cents'] as $payer=>$amount): ?>
<tr><td><code><?= $esc($payer) ?></code></td><td><?= $esc($money((int)$amount)) ?></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?>
<?php endif; ?>
<?php if($ready): ?><form action="uc090-repartiment-pagadors.php" method="post">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<p><label>UUID sol·licitud UC090 <input name="intake_request_id" maxlength="36" required value="<?= $esc($values['intake_request_id']??'') ?>"></label></p>
<p><label>Concessió UC090 <input name="approval_id" maxlength="100" required value="<?= $esc($values['approval_id']??'') ?>"></label></p>
<p><label>ID matrícula <input name="id_insc" maxlength="10" required value="<?= $esc($values['id_insc']??'') ?>"></label></p>
<p><label>UUID cobrament d’origen <input name="uuid_payment" maxlength="36" required value="<?= $esc($values['uuid_payment']??'') ?>"></label></p>
<p><label>Pagador verificat (identificador opac, només per a consulta individual)
<input name="payer_party_key" maxlength="81" value="<?= $esc($values['payer_party_key']??'') ?>"></label></p>
<p><label>Lots JSON: uuid_movement i return_cents (enter exacte)
<textarea name="assignments_json" rows="10" cols="95" maxlength="55000"><?= $esc($values['assignments_json']??'') ?></textarea></label></p>
<button name="action" value="preview">Previsualitzar atribució per pagador</button>
<button name="action" value="status" formnovalidate>Consultar registre sense modificar</button>
<button name="action" value="payer-preview" formnovalidate>Consultar només aquest pagador (sense efectes econòmics)</button>
<?php if(($result['status']??null)==='FAMILY_PAYER_ALLOCATION_PREVIEW'): ?>
<p><label><input type="checkbox" name="confirmed" value="1">
He revisat els imports i la identitat del pagador original. Autoritzo
conservar aquesta atribució com a candidat; no és un consentiment del pagador
ni una ordre de devolució o saldo.</label></p>
<button name="action" value="capture">Custodiar repartiment immutable</button>
<?php endif; ?>
</form><?php endif; ?>
<p>La legitimació de qui respon i la seva elecció EXPRESSA continuen
pendents de verificació individual. Secretaria no pot escollir entre
REFUND i CREDIT_BALANCE en nom del client.</p>
<?php if (getenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-mandat-pagador-familia.php">Autoritzar per separat el mandat verificat de cada pagador</a> (sense diners).</p>
<?php endif; ?>
<p><a href="uc090-pla-liquidacio-familia.php">Consultar pla monetari per pagador amb consentiment verificat (sense executar)</a></p>
<p><a href="uc090-revisio-pagadors-familia.php">Tornar a la revisió dels pagadors</a></p>
</main></body></html>
