<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$values=[];
try{
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1'
        || getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED')!=='1'){
        throw new RuntimeException('disabled',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('method',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_FISCAL_SECRETARY_ROLES')?:'')))));
    if($allowed===[]||array_intersect($roles,$allowed)===[]){
        throw new RuntimeException('role',403);
    }
    $csrf=$_SESSION['uc090_family_fiscal_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));$_SESSION['uc090_family_fiscal_csrf']=$csrf;
    }
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){
            throw new RuntimeException('csrf',403);
        }
        $action=$_POST['action']??null;
        if(!in_array($action,['preview','capture','status'],true)){
            throw new RuntimeException('action',422);
        }
        // A single HTML form always submits its two allocation inputs,
        // even for "status". Ignore them entirely for read-only recovery.
        $keys=['action','csrf','intake_request_id','approval_id','id_insc',
            'uuid_payment','allocation_json','unbilled_reduction_cents'];
        if($action==='capture')$keys[]='confirmed';
        $actual=array_keys($_POST);sort($keys,SORT_STRING);sort($actual,SORT_STRING);
        if($keys!==$actual)throw new RuntimeException('unexpected_fields',422);
        foreach(['intake_request_id','approval_id','id_insc','uuid_payment'] as $key){
            if(!is_string($_POST[$key]??null)||strlen($_POST[$key])>100){
                throw new RuntimeException('scope',422);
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
            throw new RuntimeException('business_scope',422);
        }
        $p=['action'=>$action,'intake_request_id'=>$values['intake_request_id'],
            'approval_id'=>$values['approval_id'],'id_insc'=>(int)$values['id_insc'],
            'uuid_payment'=>$values['uuid_payment']];
        if($action!=='status'){
            $json=$_POST['allocation_json']??null;
            $unc=$_POST['unbilled_reduction_cents']??null;
            if(!is_string($json)||strlen($json)>55000||!is_string($unc)
                ||preg_match('/^(0|[1-9][0-9]{0,11})$/D',$unc)!==1){
                throw new RuntimeException('allocation',422);
            }
            $values['allocation_json']=$json;
            $values['unbilled_reduction_cents']=$unc;
            $alloc=json_decode($json,true,24,JSON_THROW_ON_ERROR);
            if(!is_array($alloc)||!array_is_list($alloc)||count($alloc)>300){
                throw new RuntimeException('allocation_not_list',422);
            }
            foreach($alloc as $row){
                if(!is_array($row)||array_keys($row)!==['invoice_uuid','invoice_line_id','reduction_cents']
                    ||!is_int($row['invoice_line_id'])||!is_int($row['reduction_cents'])
                    ||!is_string($row['invoice_uuid'])){
                    throw new RuntimeException('allocation_not_exact',422);
                }
            }
            $p['allocation']=$alloc;$p['unbilled_reduction_cents']=(int)$unc;
        }
        $source=$p;unset($source['action']);
        $binding=hash('sha256',json_encode([$actor,$source],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        if($action==='capture'){
            $prior=$_SESSION['uc090_family_fiscal_preview']??null;
            if(($_POST['confirmed']??null)!=='1'||!is_array($prior)
                ||($prior['binding']??null)!==$binding
                ||!is_int($prior['at']??null)||$prior['at']>time()
                ||time()-$prior['at']>1800){
                throw new RuntimeException('preview_required',409);
            }
            $p['expected_plan_fingerprint']=$prior['plan_fingerprint'];
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('allocation',$actor,$roles,$p);
        if(($result['financial_effect_authorized']??null)!==false){
            throw new RuntimeException('unexpected_money_ack',503);
        }
        if($action==='preview'){
            if(($result['status']??null)!=='FAMILY_FISCAL_ALLOCATION_PREVIEW'
                ||!is_string($result['plan_fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$result['plan_fingerprint'])!==1){
                throw new RuntimeException('uncertified_preview',503);
            }
            $_SESSION['uc090_family_fiscal_preview']=[
                'binding'=>$binding,'plan_fingerprint'=>$result['plan_fingerprint'],'at'=>time()];
        }elseif($action==='capture'){
            if(($result['status']??null)!=='FAMILY_FISCAL_ALLOCATION_RECORDED'){
                throw new RuntimeException('uncertified_capture',503);
            }
            unset($_SESSION['uc090_family_fiscal_preview']);
        }elseif(!in_array($result['status']??null,
            ['FAMILY_FISCAL_ALLOCATION_RECORDED','FAMILY_FISCAL_ALLOCATION_NOT_RECORDED'],true)){
            throw new RuntimeException('uncertified_status',503);
        }
    }
}catch(Throwable $e){
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    $error='No s’ha pogut acreditar el repartiment fiscal. Consulteu el mateix REQUEST_ID abans de repetir la captura.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(int $v):string=>intdiv($v,100).','.str_pad((string)($v%100),2,'0',STR_PAD_LEFT).' €';
$presenceTag = isset($csrf) && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Repartiment fiscal de la rebaixa familiar</title><?= $presenceTag ?></head><body><main>
<h1>Assignar manualment la rebaixa entre les factures i el contracte pendent</h1>
<p>Només es registra el repartiment fiscal d’una concessió comercial ja aprovada.
Introduïu explícitament un import de reducció en <strong>cèntims</strong> per a
cadascuna de les línies fiscals de la família, incloent les que no canvien (zero).
El SIF comprova les línies i el contracte complet, sense prorratejar ni alterar
les línies d’altres participants. La part encara no facturada no genera una rectificativa.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<h2><?= $esc($result['status']??'REVISIÓ') ?></h2>
<p>Petjada del repartiment: <code><?= $esc($result['plan_fingerprint']??'') ?></code></p>
<?php if(is_array($result['fiscal_invoice_changes']??null)): ?>
<table><thead><tr><th>Factura</th><th>Reducció</th><th>Total F1 revisat</th></tr></thead><tbody>
<?php foreach($result['fiscal_invoice_changes'] as $r): ?>
<tr><td><?= $esc($r['invoice_uuid']??'') ?></td>
<td><?= $esc($money((int)($r['fiscal_reduction_cents']??0))) ?></td>
<td><?= $esc($money((int)($r['after_total_cents']??0))) ?></td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?>
<p>Reducció de l’obligació encara no facturada:
<?= $esc($money((int)($result['unbilled_reduction_cents']??0))) ?>.</p>
<?php endif; ?>
<form method="post" action="uc090-repartiment-fiscal.php">
<input type="hidden" name="csrf" value="<?= $esc($csrf??'') ?>">
<p><label>UUID sol·licitud <input name="intake_request_id" maxlength="36" required value="<?= $esc($values['intake_request_id']??'') ?>"></label></p>
<p><label>ID de concessió <input name="approval_id" maxlength="100" required value="<?= $esc($values['approval_id']??'') ?>"></label></p>
<p><label>ID de matrícula <input name="id_insc" maxlength="10" required value="<?= $esc($values['id_insc']??'') ?>"></label></p>
<p><label>UUID cobrament d’origen <input name="uuid_payment" maxlength="36" required value="<?= $esc($values['uuid_payment']??'') ?>"></label></p>
<p><label>Assignació per línia: JSON amb claus exactes invoice_uuid, invoice_line_id, reduction_cents
<textarea name="allocation_json" rows="9" cols="100" maxlength="55000"><?= $esc($values['allocation_json']??'') ?></textarea></label></p>
<p><label>Reducció no facturada en cèntims
<input name="unbilled_reduction_cents" type="text" maxlength="12" inputmode="numeric"
value="<?= $esc($values['unbilled_reduction_cents']??'0') ?>"></label></p>
<button name="action" value="preview">Previsualitzar i verificar repartiment</button>
<button name="action" value="status" formnovalidate>Consultar repartiment existent</button>
<?php if(($result['status']??null)==='FAMILY_FISCAL_ALLOCATION_PREVIEW'): ?>
<p><label><input type="checkbox" name="confirmed" value="1">
He comprovat totes les línies i la part no facturada. Autoritzo conservar aquest
repartiment fiscal immutable, no executar encara les rectificatives.</label></p>
<button name="action" value="capture">Registrar repartiment aprovat</button>
<?php endif; ?>
</form>
<p>La classificació fiscal continua requerint una decisió humana UC-074 per
cada factura, i la seva execució el servei canònic UC-005. No s’ha autoritzat
cap devolució ni saldo.</p>
<p><a href="uc090-familia-factures.php">Tornar al contracte complet</a></p>
</main></body></html>
