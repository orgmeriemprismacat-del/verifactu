<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'");
$ready=false;$error=null;$result=null;$case='';
try{
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_NOTIFICATION_CONTACT_DEV_ENABLED')!=='1')
        throw new RuntimeException('disabled',503);
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true))
        throw new RuntimeException('method',405);
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2).'/app/UC090SecretaryApprovalAccess.php';
    [$actor,$roles]=UC090SecretaryApprovalAccess::actor((bool)($configOk??false));
    $allowed=array_values(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_NOTIFICATION_CONTACT_SECRETARY_ROLES')?:'')))));
    if($allowed===[]||array_intersect($roles,$allowed)===[])throw new RuntimeException('roles',403);
    $csrf=$_SESSION['uc090_family_contact_csrf']??null;
    if(!is_string($csrf)||preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1){
        $csrf=bin2hex(random_bytes(32));$_SESSION['uc090_family_contact_csrf']=$csrf;
    }
    $proof=$_SESSION['uc090_family_contact_proof']??null;
    if(!is_string($proof)||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$proof)!==1){
        $random=random_bytes(16);$random[6]=chr((ord($random[6])&15)|64);
        $random[8]=chr((ord($random[8])&63)|128);$hex=bin2hex($random);
        $proof=substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'
            .substr($hex,16,4).'-'.substr($hex,20);
        $_SESSION['uc090_family_contact_proof']=$proof;
    }
    $ready=true;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        $action=$_POST['action']??null;
        $expected=['action','case_id','csrf','proof_id','identity_binding_id',
            'verified_email','review_statement'];
        if($action==='authorize')$expected[]='confirmed';
        $keys=array_keys($_POST);sort($keys,SORT_STRING);sort($expected,SORT_STRING);
        if($keys!==$expected||!is_string($_POST['csrf']??null)
            ||!hash_equals($csrf,$_POST['csrf'])
            ||!is_string($_POST['proof_id']??null)
            ||!hash_equals($proof,$_POST['proof_id']))
            throw new RuntimeException('csrf',403);
        $case=$_POST['case_id']??null;
        if(!is_string($case)||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$case)!==1)
            throw new RuntimeException('case',422);
        $payload=['action'=>$action,'case_id'=>$case];
        if($action==='authorize'){
            $binding=$_POST['identity_binding_id']??null;
            $email=$_POST['verified_email']??null;
            $statement=$_POST['review_statement']??null;
            if($_POST['confirmed']!=='1'
                ||!is_string($binding)
                ||preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$binding)!==1
                ||!is_string($email)||filter_var($email,FILTER_VALIDATE_EMAIL)===false
                ||!is_string($statement)||strlen(trim($statement))<30
                ||strlen($statement)>2000)throw new RuntimeException('review',422);
            $f=$_FILES['evidence']??null;
            if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK
                ||!is_int($f['size']??null)||$f['size']<1||$f['size']>2097152
                ||!is_uploaded_file($f['tmp_name']??''))throw new RuntimeException('file',422);
            $bytes=file_get_contents($f['tmp_name']);
            if(!is_string($bytes)||strlen($bytes)!==$f['size'])
                throw new RuntimeException('proof_unknown',503);
            $payload += ['identity_binding_id'=>$binding,'verified_email'=>strtolower(trim($email)),
                'proof_id'=>$proof,'evidence_base64'=>base64_encode($bytes),
                'review_statement'=>trim($statement)];
        }elseif($action!=='status')throw new RuntimeException('action',422);
        require_once dirname(__DIR__, 2).'/app/SifInternalLateDiscountFamilyClient.php';
        $result=(new SifInternalLateDiscountFamilyClient(
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:'')
        ))->call('notification-contact',$actor,$roles,$payload);
        if(($result['case_id']??null)!==$case
            ||($result['financial_effect_authorized']??null)!==false
            ||!in_array($result['status']??null,['CONTACT_REVIEWED','NOT_RECORDED'],true))
            throw new RuntimeException('ack',503);
    }
}catch(Throwable $e){
    $code=(int)$e->getCode();
    http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    $error='No s’ha pogut verificar la destinació. Consulteu el mateix cas abans de repetir.';
}
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$presenceTag = $ready && class_exists('IntranetDevPresence', false) ? IntranetDevPresence::formPageTag(false) : '';
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><title>UC090 · Contacte familiar</title><?= $presenceTag ?></head><body><main>
<h1>Contacte verificat del pagador original</h1>
<p>El correu s'ha de verificar amb prova privada. No es dedueix de l'alumne o del destinatari fiscal.</p>
<?php if($error!==null): ?><p role="alert"><?= $esc($error) ?></p><?php endif; ?>
<?php if(is_array($result)): ?><p><?= $esc($result['status']??'REVISIÓ') ?></p>
<p>Hash destinatari: <code><?= $esc($result['recipient_hash']??'') ?></code></p><?php endif; ?>
<?php if($ready): ?>
<form method="post" action="uc090-contacte-notificacio-familia.php" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
<input type="hidden" name="proof_id" value="<?= $esc($proof) ?>">
<p><label>Cas <input name="case_id" maxlength="77" required value="<?= $esc($case) ?>"></label></p>
<p><label>Identitat verificada <input name="identity_binding_id" maxlength="120"></label></p>
<p><label>Correu verificat <input name="verified_email" type="email" maxlength="254"></label></p>
<p><label>Revisió de titularitat i contacte <textarea name="review_statement" rows="4" cols="85" maxlength="2000"></textarea></label></p>
<p><label>Prova privada <input type="file" name="evidence"></label></p>
<p><label><input type="checkbox" name="confirmed" value="1">He verificat el contacte i la representació. Això no autoritza diners.</label></p>
<button name="action" value="authorize">Custodiar contacte</button>
<button name="action" value="status" formnovalidate>Consultar registre</button>
</form><?php endif; ?>
<p><a href="uc090-recuperar-notificacio-familia.php">Conciliar una notificació familiar amb ACK incert (mai reenviar)</a></p>
<p><a href="uc090-pla-liquidacio-familia.php">Tornar al pla</a></p>
</main></body></html>
