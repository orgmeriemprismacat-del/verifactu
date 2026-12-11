<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2) . '/app/UC090SecretaryFiscalAccess.php';
    UC090SecretaryFiscalAccess::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    UC090SecretaryFiscalAccess::actor((bool)($configOk ?? false));
    $csrf = UC090SecretaryFiscalAccess::csrf();
} catch (Throwable $error) {
    $code = (int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,503],true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8'); echo 'La correcció fiscal UC-090 no està disponible.'; return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-fiscal-csrf" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
<title>UC-090 · Correcció fiscal aprovada</title><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head><body><main>
<h1>Aplicar una correcció fiscal ja aprovada</h1>
<p>Aquest circuit requereix una concessió comercial UC-090 i una aprovació fiscal humana UC-074 per a la mateixa factura. No escull R1/R3/R4 ni aprova una devolució. Abast actual: una F1 original d'una sola línia que cobreixi el preu complet congelat del curs. Una factura d'una fracció no és el preu complet.</p>
<p><label>UUID de sol·licitud UC-090 <input id="f-intake" maxlength="36" spellcheck="false"></label></p>
<p><label>Identificador de concessió <input id="f-grant" maxlength="100" spellcheck="false"></label></p>
<p><label>UUID de factura original <input id="f-invoice" maxlength="36" spellcheck="false"></label></p>
<p><label>UUID de decisió UC-074 aprovada <input id="f-decision" maxlength="36" spellcheck="false"></label></p>
<p><label>JSON exacte de la correcció aprovada a UC-074<br><textarea id="f-correction" rows="12" cols="90" maxlength="24576" spellcheck="false"></textarea></label></p>
<p>El SIF contrastarà aquest contingut amb el fingerprint de l'aprovació original. No hi afegiu dades bancàries ni documents privats.</p>
<button id="f-preview" type="button">Previsualitzar correcció i import</button>
<button id="f-status" type="button">Consultar resultat o recuperar resposta</button>
<section id="f-review" hidden><h2>Previsualització fiscal</h2><p id="f-summary"></p>
<label><input id="f-ack" type="checkbox"> Confirmo l'execució de la correcció fiscal mostrada.</label>
<button id="f-confirm" type="button" disabled>Emetre la rectificativa canònica</button></section>
<section id="f-settlement" data-enabled="<?= getenv('SIF_UC090_CHOICE_OPEN_DEV_ENABLED') === '1' ? '1' : '0' ?>">
<h2>Conciliar després de la correcció fiscal</h2>
<p>Es comproven de nou els cobraments, el deute restant i els lots sense consumir. Un import positiu exigeix titularitat verificada del pagador. No s'atribueixen imports entre titulars diferents automàticament.</p>
<button id="f-settlement-preview" type="button" disabled>Consultar deute i superàvit verificats</button>
<section id="f-settlement-review" hidden>
<p id="f-settlement-summary"></p>
<label><input id="f-open-ack" type="checkbox"> Vull obrir la petició d'elecció per al pagador verificat. No estic escollint ni devolució ni saldo en nom seu.</label>
<button id="f-open-choice" type="button" disabled>Registrar elecció pendent i intenció de notificació</button>
</section>
<p>La petició no envia cap correu ni registra el consentiment del pagador. Sense superàvit només es mostra el deute restant; no es crea cap saldo ni devolució. Aquest tram està desactivat si no té autorització de configuració pròpia.</p>
</section>
<p id="f-message" role="status" aria-live="polite"></p>
<p>Una rectificativa registrada no acredita l'acceptació AEAT, el consentiment del pagador ni cap moviment de diners. En cas de resposta incerta, consulteu el resultat abans de repetir l'operació.</p>
<?php if (getenv('SIF_UC090_PAYER_ADMIN_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-autoritzar-pagador.php">Revisar i autoritzar la identitat del pagador o representant</a> (permís i prova privada independents).</p>
<?php endif; ?>
<?php if (getenv('SIF_UC090_CREDIT_SETTLEMENT_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-liquidacio-saldo.php">Revisar i liquidar a saldo el consentiment verificat del pagador</a> (permís econòmic independent; no devolució bancària).</p>
<?php endif; ?>
<?php if (getenv('SIF_UC090_REFUND_SETTLEMENT_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-liquidacio-devolucio.php">Conciliar una devolució bancària ja confirmada externament</a> (permís de liquidació REFUND independent, sense ordenar una transferència).</p>
<?php endif; ?>
<?php if (getenv('SIF_UC090_NOTIFICATION_RECONCILIATION_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-recuperar-notificacio.php">Recuperar l’acceptació d’una notificació amb prova del proveïdor</a> (permís independent, sense reenviar el correu).</p>
<?php endif; ?>
<?php if (getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-repartiment-fiscal.php">Aprovar el repartiment fiscal per línia i part no facturada</a> (permís propi, no emet factures).</p>
<?php endif; ?>
<?php if (getenv('SIF_UC090_FAMILY_FISCAL_EXECUTE_DEV_ENABLED') === '1'): ?>
<p><a href="uc090-rectificatives-familia.php">Executar i recuperar rectificatives de tota la família via UC-074/UC-005</a> (permís fiscal independent, no mou diners).</p>
<?php endif; ?>
<p><a href="uc090-aprovar-descompte.php">Tornar a la concessió comercial</a></p>
</main><script defer src="/js/uc090-correccio-fiscal.js"></script></body></html>
