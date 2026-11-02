<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {http_response_code(405);return;}
if(!in_array(getenv('SIF_ENV'),['development','preproduction'],true)
    || getenv('WEB_UC116_ACCEPTANCE_ENABLED')!=='1') {http_response_code(503);echo 'Servei no disponible.';return;}
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Confirmar tarifa després de revisió · PrisMa</title></head><body>
<main><h1>Confirmació del preu del curs</h1>
<p>La documentació presentada s’ha revisat. El preu del curs pot haver canviat. No es farà cap cobrament en aquesta pàgina.</p>
<button type="button" id="uc116-preview">Revisar oferta</button>
<p id="uc116-amount"></p>
<section id="uc116-terms" hidden>
<label><input type="checkbox" id="uc116-confirm"> He revisat el nou preu i accepto expressament aquesta oferta.</label>
<button type="button" id="uc116-accept">Acceptar el nou preu</button></section>
<p id="uc116-status" role="status" aria-live="polite"></p>
<p>Si has perdut el token privat original, recupera un comprovant V2 nou des del portal o Secretaria. Per accedir a aquesta oferta, utilitza el nou token en aquest enllaç dins del termini autoritzat; recuperar un comprovant no habilita per si mateix cap cobrament.</p>
<section aria-label="Recuperar comprovant privat">
<label for="uc116-reissued-link">Enllaç de comprovant V2 reemès pel portal o Secretaria</label>
<input id="uc116-reissued-link" type="password" autocomplete="off" spellcheck="false" maxlength="700"
       aria-describedby="uc116-reissue-help" />
<button type="button" id="uc116-use-reissue">Verificar enllaç recuperat</button>
<p id="uc116-reissue-help"><small>Enganxa l'enllaç complet i privat rebut pel canal autenticat.
El comprovant no s'emmagatzema aquí ni genera cap cobrament.</small></p>
</section>
</main><script type="module" src="/js1619773569/uc116-accept-offer.js"></script></body></html>
