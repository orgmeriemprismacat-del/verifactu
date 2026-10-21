<?php
declare(strict_types=1);
require_once __DIR__.'/SifFactRelationAccess.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'unsafe-inline'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'");
$user=null;$intranet=null;
try {
    if (!SifFactRelationAccess::enabled()) throw new RuntimeException('Servei no disponible',503);
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') throw new RuntimeException('Mètode no permès',405);
    require_once __DIR__.'/LegacyInvoiceReadContext.php';
    require_once __DIR__.'/LegacyInvoiceMutationAuthorization.php';
    require_once __DIR__.'/SifAuthenticatedActor.php';
    [$user,$intranet]=LegacyInvoiceReadContext::open();
    $actor=SifFactRelationAccess::resolve($user,$intranet);
    $csrf=SifFactRelationAccess::token();
    // Scope the persisted browser retry to this actor AND this private PAY
    // destination; a DEV/PRE selection change must not replay in another SIF.
    // Only the digest reaches HTML, never the destination configuration.
    $actorHash=hash('sha256',implode("\n",[
        $actor['actor_id'],
        strtolower(trim((string)(getenv('SIF_ENV')?:getenv('PRISMA_ENV')?:'local'))),
        trim((string)(getenv('SIF_UC044_API_URL')?:'')),
    ]));
} catch(Throwable $error) {
    $code=$error->getCode();http_response_code(is_int($code)&&$code>=400&&$code<=599?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot accedir al manteniment de relacions.';
    return;
} finally {
    if (class_exists('LegacyInvoiceReadContext',false)) LegacyInvoiceReadContext::persist($user,$intranet);
}
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Relacions de facturació · PrisMa</title>
<style>
body{font:16px/1.5 system-ui,sans-serif;color:#203338;background:#f3f6f5;margin:0}main{max-width:1100px;margin:2rem auto;padding:1.5rem;background:white;border-radius:12px}h1{margin-top:0}label{display:block;margin:.8rem 0}input,select,button{font:inherit;padding:.55rem;border:1px solid #9aaca8;border-radius:5px}input[type=text]{width:min(90%,500px)}button{background:#155e55;color:white;cursor:pointer}button:disabled{opacity:.5;cursor:default}table{width:100%;border-collapse:collapse;margin:1rem 0;font-size:.9rem}th,td{text-align:left;padding:.5rem;border-bottom:1px solid #dce5e1;overflow-wrap:anywhere}section{margin-top:1.5rem}#message{white-space:pre-wrap;padding:.8rem;background:#edf4f1}#preview{border-left:4px solid #155e55;padding:1rem}fieldset{border:1px solid #dce5e1;border-radius:8px}small{color:#4b6059}
</style><script src="js/facturacio-relacions.js" defer></script></head>
<body><main id="uc044" data-csrf="<?=htmlspecialchars($csrf,ENT_QUOTES,'UTF-8')?>" data-actor="<?=$actorHash?>" data-write="<?=$actor['can_write']?'1':'0'?>">
<h1>Relacions de facturació</h1>
<p>Consulta l’origen d’una factura i els seus vincles de grup. Els canvis d’aquesta pantalla afecten el vincle documental; no modifiquen la factura ni els cobraments.</p>
<form id="lookup"><label>UUID de factura <input id="invoice" type="text" required autocomplete="off" pattern="[a-f0-9-]{36}"></label><button>Consultar</button></form>
<p id="message" role="status" aria-live="polite">Introdueix la factura que vols revisar.</p>
<section id="evidence" hidden><h2>Origen i vincles</h2><p id="invoiceInfo"></p><div id="sources"></div><div id="links"></div></section>
<section id="maintenance" hidden><h2>Manteniment del vincle</h2>
<form id="planning"><fieldset id="fields"><label>Vincle WEB <select id="link" required></select></label>
<label>Acció <select id="operation"><option value="MARK_REVIEW">Marcar per revisar</option><option value="VERIFY_LINK">Verificar el vincle actual</option><option value="REPAIR_GROUP">Corregir el grup del vincle</option></select></label>
<label>Grup correcte, només per corregir <input id="target" type="number" min="1" max="2147483647"></label>
<label>Motiu <select id="reason"><option value="LINK_QUARANTINE">Vincle pendent de revisió</option><option value="MANUAL_VERIFICATION">Verificació manual</option><option value="MAPPING_MISMATCH">Discrepància del grup</option></select></label>
<button>Previsualitzar el canvi</button></fieldset></form>
<div id="preview" hidden><div id="difference"></div><label><input id="ack" type="checkbox"> He revisat el vincle i confirmo aquest canvi.</label><button id="confirm" type="button" disabled>Confirmar</button></div>
</section><section id="history" hidden><h2>Historial</h2><div id="historyRows"></div><button id="older" type="button" hidden>Veure operacions anteriors</button></section>
</main></body></html>
