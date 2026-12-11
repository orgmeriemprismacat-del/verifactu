<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$error=null;$result=null;$ready=false;$values=[];
try {
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED')!=='1'
        ||getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED')!=='1') {
        throw new RuntimeException('UC090 family mandates disabled.',503);
    }
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_PAYER_MANDATE_SECRETARY_ROLES')?:'')))));
    if($allowed===[] || array_intersect($roles,$allowed)===[]
        ||in_array('EXTERNAL_CAMPUS',$roles,true)) {
        throw new RuntimeException('UC090_FAMILY_MANDATE_ROLE_DENIED',403);
    }
    $csrf=$_SESSION['uc090_family_mandate_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));
        $_SESSION['uc090_family_mandate_csrf']=$csrf;
    }
    $mandate=$_SESSION['uc090_family_mandate_uuid']??null;
    if(!is_string($mandate)||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$mandate)!==1){
        $bytes=random_bytes(16);
        $bytes[6]=chr((ord($bytes[6])&15)|64);
        $bytes[8]=chr((ord($bytes[8])&63)|128);
        $hex=bin2hex($bytes);
        $mandate=substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4)
            .'-'.substr($hex,16,4).'-'.substr($hex,20);
        $_SESSION['uc090_family_mandate_uuid']=$mandate;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){
            throw new RuntimeException('UC090_FAMILY_MANDATE_CSRF_DENIED',403);
        }
        $action=$_POST['action']??null;
        if(!in_array($action,['mandate-open','mandate-status'],true)){
            throw new RuntimeException('UC090_FAMILY_MANDATE_ACTION_INVALID',422);
        }
        $fields=['action','csrf','intake_request_id','approval_id','id_insc',
            'uuid_payment','payer_party_key','identity_binding_id','mandate_id',
            'ttl_seconds','review_statement'];
        if($action==='mandate-open')$fields[]='confirmed';
        $found=array_keys($_POST);sort($fields,SORT_STRING);sort($found,SORT_STRING);
        if($fields!==$found)throw new RuntimeException('UC090_FAMILY_MANDATE_FIELDS_INVALID',422);
        foreach(['intake_request_id','approval_id','id_insc','uuid_payment',
            'payer_party_key','identity_binding_id','review_statement','ttl_seconds'] as $field){
            if(!is_string($_POST[$field]??null)||strlen($_POST[$field])>2000){
                throw new RuntimeException('UC090_FAMILY_MANDATE_FIELD_INVALID',422);
            }
            $values[$field]=trim($_POST[$field]);
        }
        if(!is_string($_POST['mandate_id']??null)
            ||!hash_equals($mandate,$_POST['mandate_id'])
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$values['intake_request_id'])!==1
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$values['uuid_payment'])!==1
            ||preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$values['approval_id'])!==1
            ||preg_match('/^[1-9][0-9]{0,9}$/D',$values['id_insc'])!==1
            ||(int)$values['id_insc']>2147483647
            ||preg_match('/^verified-receipt-[a-f0-9]{64}$/D',$values['payer_party_key'])!==1){
            throw new RuntimeException('UC090_FAMILY_MANDATE_SCOPE_INVALID',422);
        }
        $payload=['action'=>$action,'intake_request_id'=>$values['intake_request_id'],
            'approval_id'=>$values['approval_id'],'id_insc'=>(int)$values['id_insc'],
            'uuid_payment'=>$values['uuid_payment'],
            'payer_party_key'=>$values['payer_party_key']];
        if($action==='mandate-open'){
            if(($_POST['confirmed']??null)!=='1'
                ||preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$values['identity_binding_id'])!==1
                ||strlen($values['review_statement'])<30
                ||!ctype_digit($values['ttl_seconds'])
                ||(int)$values['ttl_seconds']<60
                ||(int)$values['ttl_seconds']>604800){
                throw new RuntimeException('UC090_FAMILY_PRIVATE_REVIEW_REQUIRED',422);
            }
            $file=$_FILES['evidence']??null;
            if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK
                ||!is_int($file['size']??null)||$file['size']<1||$file['size']>2097152
                ||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])){
                throw new RuntimeException('UC090_FAMILY_PRIVATE_PROOF_REQUIRED',422);
            }
            $bytes=file_get_contents($file['tmp_name']);
            if(!is_string($bytes)||strlen($bytes)!==$file['size']){
                throw new RuntimeException('UC090_FAMILY_PROOF_READ_FAILED',503);
            }
            $payload += [
                'identity_binding_id'=>$values['identity_binding_id'],
                'mandate_id'=>$mandate,
                'ttl_seconds'=>(int)$values['ttl_seconds'],
                'review_statement'=>$values['review_statement'],
                'evidence_base64'=>base64_encode($bytes)
            ];
            unset($bytes);
        }
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('payer-allocation',$actor,$roles,$payload);
        if(($result['financial_effect_authorized']??null)!==false
            ||($result['payer_consent_verified']??null)!==false
            ||!in_array($result['status']??null,
                ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT','NOT_RECORDED'],true)
            ||!is_string($result['case_id']??null)
            ||!str_starts_with($result['case_id'],'UC090.FAMILY.')){
            throw new RuntimeException('UC090_FAMILY_MANDATE_ACK_INVALID',503);
        }
    }
}catch(Throwable $error){
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    $error='No s’ha pogut confirmar el mandat familiar. Consulteu el mateix expedient abans de repetir; no s’ha ordenat cap moviment econòmic.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(true) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>UC-090 · Autoritzar el pagador d'una família</title><?= $presenceTag ?></head><body><main>
<h1>Mandat verificat de cada pagador original</h1>
<p>Cal haver custodit prèviament els lots i la seva titularitat, i disposar
d’un vincle fiscal/documental verificat de la persona que respon o representa
l’empresa. Aquesta autorització no és la tria del pagador.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?>
<p>Estat: <strong><?= $esc($result['status']??'REVISIÓ') ?></strong></p>
<p>Referència de l’elecció del pagador: <code><?= $esc($result['case_id']??'') ?></code></p>
<p>Import candidat: <?= $esc((string)($result['candidate_cents']??'no verificat')) ?> cèntims.</p>
<p>El pagador pot consultar aquesta referència a l’espai autenticat del campus,
sense necessitat de reintroduir imports, NIF ni comptes bancaris.</p>
<?php endif; ?>
<?php if($ready): ?>
<form action="uc090-mandat-pagador-familia.php" method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<input type="hidden" name="mandate_id" value="<?= $esc($mandate) ?>">
<p><label>UUID sol·licitud <input name="intake_request_id" maxlength="36" required value="<?= $esc($values['intake_request_id']??'') ?>"></label></p>
<p><label>Concessió <input name="approval_id" maxlength="100" required value="<?= $esc($values['approval_id']??'') ?>"></label></p>
<p><label>Matrícula <input name="id_insc" maxlength="10" required value="<?= $esc($values['id_insc']??'') ?>"></label></p>
<p><label>UUID cobrament d'origen <input name="uuid_payment" maxlength="36" required value="<?= $esc($values['uuid_payment']??'') ?>"></label></p>
<p><label>Identificador opac del pagador <input name="payer_party_key" maxlength="81" required value="<?= $esc($values['payer_party_key']??'') ?>"></label></p>
<p><label>Vincle d'identitat verificat <input name="identity_binding_id" maxlength="120" value="<?= $esc($values['identity_binding_id']??'') ?>"></label></p>
<p><label>Vigència del mandat en segons (60–604800) <input name="ttl_seconds" maxlength="6" value="<?= $esc($values['ttl_seconds']??'604800') ?>"></label></p>
<p><label>Motiu de la revisió i prova de representació</label>
<textarea name="review_statement" rows="4" cols="90" maxlength="2000"><?= $esc($values['review_statement']??'') ?></textarea></p>
<p><label>Prova privada revisada (màxim 2 MiB) <input type="file" name="evidence"></label></p>
<p><label><input type="checkbox" name="confirmed" value="1">
He revisat les dades, el pagador original i la representació vigent.
Autoritzo el mandat perquè la persona legitimada respongui, no cap
devolució ni saldo.</label></p>
<button type="submit" name="action" value="mandate-open">Custodiar i autoritzar el mandat</button>
<button type="submit" name="action" value="mandate-status" formnovalidate>Consultar l'expedient sense canviar-lo</button>
</form>
<?php endif; ?>
<p>El consentiment s’ha de registrar des del campus autenticat. Sense resposta
expressa no pot haver-hi cap liquidació.</p>
<p><a href="uc090-repartiment-pagadors.php">Tornar al repartiment de pagadors</a></p>
</main></body></html>
