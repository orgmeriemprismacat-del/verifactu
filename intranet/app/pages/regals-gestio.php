<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'");
$root=dirname(__DIR__,2);
$method=$_SERVER['REQUEST_METHOD']??'';
try {
    if (!in_array($method,['GET','POST'],true)) throw new RuntimeException('Mètode no admès',405);
    require_once $root.'/app/IntranetGiftCardAccess.php';
    $user=IntranetGiftCardAccess::open();
    if ($method==='POST') {
        IntranetGiftCardAccess::assertPost();
        if (!preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD',trim((string)($_SERVER['CONTENT_TYPE']??'')))) throw new RuntimeException('JSON requerit',415);
        $raw=file_get_contents('php://input',false,null,0,4097);
        if (!is_string($raw)||strlen($raw)>4096) throw new RuntimeException('Petició massa gran',413);
        try {$cmd=json_decode($raw,true,16,JSON_THROW_ON_ERROR);} catch(JsonException) {throw new RuntimeException('JSON invàlid',422);}
        $action=is_array($cmd)?($cmd['action']??null):null;
        if ($action==='recover_confirmation') {
            if (getenv('INTRA_UC018_CONFIRMATION_RECOVERY_ENABLED')!=='1') throw new RuntimeException('Recuperació desactivada',503);
            IntranetGiftCardAccess::assertAccess($user,true);
            [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
            $roles=array_values(array_filter(array_map('strval',$roles),static fn($r)=>preg_match('/^[1-9][0-9]{0,9}$/D',$r)===1));
            $allowed=array_filter(array_map('trim',explode(',',(string)getenv('SIF_UC018_CONFIRMATION_RECOVERY_ROLES'))));
            if (!array_intersect($roles,$allowed)) throw new RuntimeException('Permís de recuperació no concedit',403);
            $roles[]='INTRANET_GIFT_CONFIRMATION_RECOVERY_GRANTED';
            $keys=array_keys($cmd);sort($keys);
            $id=$cmd['enrollment_id']??null;
            $identity=$cmd['recipient_identity']??null;
            $type=$cmd['recipient_document_type']??null;
            $country=$cmd['recipient_issuer_country']??null;
            $ref=$cmd['verification_ref']??null;
            if ($keys!==['action','enrollment_id','recipient_document_type','recipient_identity','recipient_issuer_country','verification_ref','verified']
                || !is_int($id)||$id<1||$id>2147483647
                || !is_string($identity)||strlen($identity)>80
                || !is_string($type)||!in_array($type,['LEGACY','DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'],true)
                || !is_string($country)
                || !is_string($ref)||!preg_match('/^[A-Za-z0-9._:-]{3,100}$/D',$ref)
                || ($cmd['verified']??null)!==true) throw new RuntimeException('Verificació incompleta',422);
            $identity=strtoupper(trim($identity));
            $country=strtoupper(trim($country));
            if (in_array($type,['DNI','NIE'],true)) {
                $identity=(string)preg_replace('/[\s.\-]+/u','',$identity);
                if ($country!=='ES') throw new RuntimeException('País emissor no vàlid',422);
            }
            if ($identity===''||strlen($identity)>30
                || preg_match('/[^\x20-\x7e]/',$identity)
                || ($type==='LEGACY' ? $country!=='' : preg_match('/^[A-Z]{2}$/D',$country)!==1)
                || ($type!=='LEGACY' && preg_match('/\A[A-Z0-9][A-Z0-9 .\/-]*[A-Z0-9]\z/D',$identity)!==1)) {
                throw new RuntimeException('Identificació no vàlida',422);
            }
            $command=['enrollment_id'=>$id,'verified_recipient_document_key'=>'person:id:'.hash('sha256','UC087-GIFT-V2|'.$type.'|'.$country.'|'.$identity),
                'verification_ref_hash'=>hash('sha256',$ref)];
            unset($identity,$type,$country,$ref,$cmd,$raw);
            session_write_close();
            require_once $root.'/app/SifInternalApiClient.php';
            $key=(string)getenv('SIF_UC018_RECOVERY_KEY_ID');
            $secret=(string)getenv('SIF_UC018_RECOVERY_SECRET');
            $r=(new SifInternalApiClient(keyId:$key,secret:$secret))->recoverGiftConfirmation($actor,$roles,$command);
            if (($r['ok']??null)!==true || ($r['_http_status']??null)!==200 || ($r['enrollment_id']??null)!==$id
                || ($r['status']??null)!=='CONFIRMED' || !is_string($r['url']??null)
                || !preg_match('~^https://pay-dev\.prisma\.cat/bescanvia/confirmacio/\#giftconf2\.[A-Za-z0-9_-]{1,502}$~D',$r['url'])) {
                throw new RuntimeException('Recuperació no disponible',409);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>true,'url'=>$r['url']],JSON_THROW_ON_ERROR);
            return;
        }
        if(!in_array($action,['inspect','download','resend'],true)) throw new RuntimeException('Acció no vàlida',422);
        [$actor,$roles]=IntranetGiftCardAccess::signedActor($user,$action==='resend');
        session_write_close();
        require_once $root.'/app/SifInternalApiClient.php';
        $r=(new SifInternalApiClient())->manageGiftCard($actor,$roles,$cmd);
        if (($r['ok']??null)!==true || ($r['_http_status']??null)!==($action==='resend'?202:200)) {
            throw new RuntimeException('Operació REGAL no disponible',(int)($r['_http_status']??503));
        }
        if ($action==='download') {
            $encoded=$r['pdf_base64']??null;
            $hash=$r['pdf_sha256']??null;
            if (!is_string($encoded)||strlen($encoded)>27962028||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('Document no verificable',502);
            $bytes=base64_decode($encoded,true);
            if(!is_string($bytes)||strlen($bytes)>20971520||!str_starts_with($bytes,'%PDF-')||!hash_equals($hash,hash('sha256',$bytes))) throw new RuntimeException('Document no verificable',502);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="targeta-regal.pdf"');
            header('Content-Length: '.strlen($bytes));
            echo $bytes;
            return;
        }
        $keys=$action==='inspect'
            ?['ok','gift_id','entitlement_status','expires_at','payment_status','delivery_status','document_ready','document_status','smtp_accepted','fiscal_delivery_scope','resends']
            :['ok','uuid_notification','status','idempotency_reused'];
        http_response_code($action==='resend'?202:200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_intersect_key($r,array_flip($keys)),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        return;
    }
    $csrf=htmlspecialchars(IntranetGiftCardAccess::csrf(),ENT_QUOTES,'UTF-8');
    $canResend=false;
    try {IntranetGiftCardAccess::assertAccess($user,true);$canResend=true;}catch(Throwable){}
    $canRecover=false;
    if ($canResend && getenv('INTRA_UC018_CONFIRMATION_RECOVERY_ENABLED')==='1') {
        [, $currentRoles]=SifAuthenticatedActor::fromUser($user);
        $recoveryRoles=array_filter(array_map('trim',explode(',',(string)getenv('SIF_UC018_CONFIRMATION_RECOVERY_ROLES'))));
        $canRecover=(bool)array_intersect(array_map('strval',$currentRoles),$recoveryRoles);
    }
    require_once $root.'/app/IntranetDevSectionLayout.php';
    $giftBufferLevel = ob_get_level();
    ob_start();
    ?>
<section id="gift-recovery" data-csrf="<?= $csrf ?>" data-can-resend="<?= $canResend?'1':'0' ?>">
<p>Consulta el regal comprat, recupera el document original o demana un reenviament al comprador. No es crea cap codi ni factura nova.</p>
<form id="gift-search"><label for="gift-id">Identificador del regal</label>
<div class="actions"><input id="gift-id" type="number" min="1" max="2147483647" step="1" required autocomplete="off">
<button type="submit">Consultar</button></div></form>
<p id="gift-status" role="status" aria-live="polite"></p>
<section id="gift-details" hidden><h2>Estat del regal</h2><dl id="gift-fields"></dl>
<button id="gift-download" type="button" disabled>Descarregar la targeta original</button>
<section id="gift-resend" hidden><h2>Reenviar al comprador</h2>
<p>Només si l'enviament original està acreditat i la targeta està disponible. La petició s'incorpora a la cua; no equival a un enviament confirmat.</p>
<label><input id="gift-confirm" type="checkbox"> Confirmo que vull reenviar el mateix PDF al comprador original.</label>
<button id="gift-send" type="button" disabled>Posar reenviament a la cua</button>
</section>
<h2>Històric de reenviaments</h2><ul id="gift-history"></ul></section>
<?php if($canRecover): ?>
<section aria-labelledby="gift-confirmation-heading">
<h2 id="gift-confirmation-heading">Recuperar la confirmació del bescanvi</h2>
<p>Només per a matrícules ja confirmades. Verifica prèviament la identitat i titularitat del destinatari amb el procediment de Secretaria; les dades del formulari no són, per si soles, una prova d'identitat.</p>
<form id="gift-confirmation-form" autocomplete="off">
<label for="gift-enrollment">Identificador de matrícula</label>
<input id="gift-enrollment" type="number" min="1" max="2147483647" step="1" required>
<label for="gift-recipient-id">Document identificatiu del destinatari verificat</label>
<input id="gift-recipient-id" type="text" maxlength="30" required autocomplete="off">
<label for="gift-recipient-type">Tipus de document verificat</label>
<select id="gift-recipient-type" required>
<option value="">Selecciona el tipus</option><option value="DNI">DNI</option><option value="NIE">NIE</option>
<option value="PASSAPORT">Passaport</option><option value="DOC_ID_ESTRANGER">Document estranger</option>
<option value="ALTRE_ACREDITATIU">Altre acreditatiu</option><option value="LEGACY">Històric sense classificació</option>
</select>
<label for="gift-recipient-country">País emissor (codi ISO de dues lletres; buit només en històrics sense classificació)</label>
<input id="gift-recipient-country" type="text" maxlength="2" pattern="[A-Za-z]{2}" autocomplete="off">
<label for="gift-verification-ref">Referència interna de verificació (sense dades personals)</label>
<input id="gift-verification-ref" type="text" minlength="3" maxlength="100" pattern="[A-Za-z0-9._:-]{3,100}" required>
<label><input id="gift-identity-verified" type="checkbox" required> He verificat la identitat del destinatari i la seva titularitat sobre aquesta matrícula.</label>
<button id="gift-confirmation-submit" type="submit">Generar enllaç temporal de confirmació</button>
</form>
<p id="gift-confirmation-status" role="status" aria-live="polite"></p>
<div id="gift-confirmation-result" hidden>
<p>Enllaç vàlid durant 15 minuts. Facilita'l exclusivament al titular verificat per un canal autoritzat. No és una acreditació de lliurament del correu original.</p>
<label for="gift-confirmation-link">Enllaç de confirmació</label>
<input id="gift-confirmation-link" type="text" readonly autocomplete="off">
<button id="gift-confirmation-copy" type="button">Copiar enllaç</button>
</div>
</section>
<?php endif; ?>
</section>
<?php
    $fragment = (string) ob_get_clean();
    $shell = IntranetDevSectionLayout::render($user, '/regals-gestio.php', $fragment);
    if ($shell === null) throw new RuntimeException('Gestió no disponible', 503);
    // GET only: shared logout posts to the same origin. POST keeps its original CSP.
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gestió de targetes regal · PrisMa</title>
<link rel="stylesheet" href="/assets/vendor/bootstrap.min.css">
<?= IntranetDevSectionLayout::assets() ?>
<link rel="stylesheet" href="/css/gift-card-recovery.css?v=<?= substr((string) hash_file('sha256', $root . '/public/css/gift-card-recovery.css'), 0, 12) ?>">
<script defer src="/js/gift-card-recovery.js?v=uc087-doc-v2"></script></head>
<body class="portal-page intra-theme--dev"><?= $shell ?></body></html>
<?php
} catch(Throwable $e) {
    if (isset($giftBufferLevel)) while (ob_get_level() > $giftBufferLevel) ob_end_clean();
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405,409,413,415,422,503],true)?$status:503);
    if($method==='POST'){
        header('Content-Type: application/json; charset=utf-8');
        echo '{"ok":false,"status":"GIFT_CARD_RECOVERY_UNAVAILABLE"}';
    }else{
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Gestió de targetes regal no disponible o no autoritzada.';
    }
}
