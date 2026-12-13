<?php

declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/CreditCreationAccess.php';
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $_GET !== []) throw new RuntimeException('GET without query required', 405);
    CreditCreationAccess::authorize(false);
    new CreditCreationClient();
    $csrf = IntranetMutationCsrf::token('uc029_credit_creation');
} catch (Throwable $e) {
    [$status, $result] = CreditCreationAccess::error($e); http_response_code($status);
    header('Content-Type: application/json; charset=utf-8'); echo json_encode($result, JSON_UNESCAPED_UNICODE); return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Crear saldo · PrisMa</title><link rel="stylesheet" href="/css/credit-creation.css">
<script src="/js/credit-creation.js" defer></script><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head><body>
<main id="credit-creation" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<a href="/factura-tractament.php">← Revisió de factures</a><h1>Crear saldo a favor</h1>
<p>Conserva diners reals alliberats per una rectificativa. Per a baixes i canvis de curs, utilitza el seu expedient de liquidació.</p>
<form id="credit-proposal" autocomplete="off">
<fieldset><legend>Origen dels diners</legend>
<label>UUID de factura origen<input name="uuid_factura_origen" required maxlength="36"></label>
<label>UUID de rectificativa emesa<input name="uuid_factura_rectificativa" required maxlength="36"></label>
<label>Inscripció d’origen<input name="source_enrollment_id" inputmode="numeric" pattern="[1-9][0-9]*" required></label>
<label>Import a conservar en euros<input name="amount" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" required></label>
</fieldset><fieldset><legend>Titular del dret econòmic</legend>
<p>Comprova qui té dret als diners. El receptor fiscal i l’alumne no acrediten per si sols la titularitat del saldo.</p>
<label>Tipus<select name="holder_type"><option value="PERSON">Persona</option><option value="ENTITY">Empresa o entitat</option></select></label>
<label>Nom o raó social<input name="holder_name" maxlength="180" required></label>
<label>Document identificatiu<input name="holder_nif_cif" maxlength="20" required></label>
<label>Relació amb el cobrament<select name="ownership_basis"><option value="DIRECT">Pagador titular del dret</option><option value="THIRD_PARTY">Pagador per compte d’un tercer</option><option value="ASSIGNMENT">Cessió documentada del dret</option></select></label>
<label>Referència privada de la prova de titularitat<input name="ownership_evidence_ref" maxlength="120" required></label>
<label>Referència de la decisió del client de conservar saldo<input name="consent_evidence_ref" maxlength="120" required></label>
<label>Motiu de l’alta<textarea name="reason" maxlength="500" required></textarea></label>
<label class="check"><input type="checkbox" name="ownership_confirmed" required>He comprovat la titularitat i la representació, si correspon, amb l’evidència referenciada.</label>
<label class="check"><input type="checkbox" name="consent_confirmed" required>Consta la decisió del client de conservar aquest import com a saldo.</label>
<p>Introdueix referències d’expedient, sense adjuntar documents, URLs ni dades bancàries.</p>
</fieldset><button type="submit">Previsualitzar saldo</button></form>
<p id="credit-status" role="status" aria-live="polite"></p>
<section id="credit-preview" hidden aria-label="Proposta de saldo"><h2>Revisa abans de confirmar</h2><div id="credit-summary"></div>
<button id="credit-confirm" type="button">Confirmar l’alta de saldo</button></section>
<section aria-label="Recuperar una operació"><h2>Consultar el resultat</h2><form id="credit-recovery"><label>Referència del cas<input id="credit-case" pattern="[a-f0-9]{64}" maxlength="64" required></label><button>Consultar estat</button></form></section>
<section><h2>Saldos pendents de revisió manual</h2><p>La revisió no fa caducar el saldo ni en redueix l’import.</p><button id="credit-review-list" type="button">Consultar saldos antics</button><div id="credit-reviews"></div></section>
<noscript>Activa JavaScript per preparar i confirmar el saldo.</noscript></main></body></html>
