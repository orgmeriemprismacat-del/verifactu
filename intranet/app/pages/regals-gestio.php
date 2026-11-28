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
        if (in_array($action, ['inspect_recovery', 'recover_redemption'], true)) {
            [$actor, $roles] = IntranetGiftCardAccess::signedRedemptionActor($user);
            session_write_close();
            require_once $root.'/app/SifInternalApiClient.php';
            $r = (new SifInternalApiClient())->manageGiftRedemptionRecovery($actor, $roles, $cmd);
            if (($r['ok'] ?? null) !== true || ($r['_http_status'] ?? null) !== 200) {
                throw new RuntimeException('Recuperació de bescanvi no disponible', (int) ($r['_http_status'] ?? 503));
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array_intersect_key($r, array_flip([
                'ok', 'gift_id', 'enrollment_id', 'status', 'entitlement_status',
                'legacy_link_status', 'notification_count', 'mail_sent', 'review_token',
            ])), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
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
    $canRecoverRedemption = false;
    try { IntranetGiftCardAccess::signedRedemptionActor($user); $canRecoverRedemption = true; } catch (Throwable) {}
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gestió de targetes regal · PrisMa</title><link rel="stylesheet" href="/css/gift-card-recovery.css">
<script defer src="/js/gift-card-recovery.js"></script></head>
<body><main id="gift-recovery" data-csrf="<?= $csrf ?>" data-can-resend="<?= $canResend?'1':'0' ?>">
<a href="/home/">Tornar a la intranet</a>
<h1>Gestió de targetes regal</h1>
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
<?php if ($canRecoverRedemption): ?>
<section id="gift-redemption-recovery"><h2>Recuperar un bescanvi interromput</h2>
<p>Cal haver verificat prèviament la titularitat amb el procediment de Secretaria. Recupera la matrícula original; no crea cap inscripció, cobrament o factura nova.</p>
<form id="gift-redemption-search">
<label for="redemption-gift-id">Identificador del regal</label>
<input id="redemption-gift-id" type="number" min="1" max="2147483647" step="1" required autocomplete="off">
<label for="redemption-enrollment-id">Identificador de la matrícula</label>
<input id="redemption-enrollment-id" type="number" min="1" max="2147483647" step="1" required autocomplete="off">
<button type="submit">Consultar bescanvi</button>
</form>
<p id="redemption-status" role="status" aria-live="polite"></p>
<div id="redemption-details" hidden>
<label><input id="redemption-confirm" type="checkbox"> He verificat la titularitat i confirmo que cal recuperar exactament aquesta matrícula.</label>
<button id="redemption-retry" type="button" disabled>Recuperar el bescanvi</button>
</div></section>
<?php endif; ?>
</main></body></html>
<?php
} catch(Throwable $e) {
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
