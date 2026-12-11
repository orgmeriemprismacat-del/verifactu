<?php

declare(strict_types=1);

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new RuntimeException('Petició GET requerida', 405);
    }
    require_once dirname(__DIR__, 2) . '/app/SifSchoolPayerAdminAccess.php';
    SifSchoolPayerAdminAccess::open();
    $csrf = htmlspecialchars(IntranetMutationCsrf::token('school_payer_admin'), ENT_QUOTES, 'UTF-8');
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405], true) ? $code : 503);
    exit('Gestió del pagador escolar no disponible.');
}
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Assumpció de deute per escola · PrisMa</title>
<link rel="stylesheet" href="/css/sif-payment-link-admin.css">
<script defer src="/js/sif-school-payer-admin.js"></script><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main id="school-payer-admin" data-csrf="<?= $csrf ?>">
<h1>Assumpció del pendent d’un grup per escola</h1>
<p>Consulta el saldo del SIF. Els cobraments anteriors i els destinataris de les factures emeses es conserven.</p>
<form id="school-payer-form" autocomplete="off">
<label>UUID de l’operació del grup<input name="uuid_operation" required maxlength="36"></label>
<label>IDPAG del grup<input name="idpag" type="number" min="1" step="1" required></label>
<label>Referència de l’escola responsable<input name="school_party_ref" required maxlength="120"></label>
<label>Referència de la decisió administrativa<input name="authorization_ref" required maxlength="120"></label>
<label>Versió de la decisió<input name="decision_version" type="number" min="1" step="1" value="1" required></label>
<label>Decisió i evidència de l’assumpció del pendent<textarea name="statement" required maxlength="2000"></textarea></label>
<p>El canvi de pagador conserva els destinataris fiscals originals. Una factura a nom de l’escola requereix un circuit fiscal independent.</p>
<button type="button" id="school-preview">Consultar i preparar la decisió</button>
<button type="button" id="school-history">Consultar l’historial</button>
<div id="school-debt-summary" aria-live="polite"></div>
<label><input type="checkbox" id="school-confirm" disabled>Confirmo que l’escola assumeix tot el pendent mostrat i que s’invaliden els enllaços individuals afectats.</label>
<button type="submit" id="school-commit" disabled>Registrar l’assumpció i revocar els enllaços antics</button>
</form>
<p id="school-status" role="status" aria-live="polite"></p>
<p>La nova via de pagament escolar encara no està disponible. No s’emet cap factura ni es registra cap cobrament des d’aquesta pantalla.</p>
</main></body></html>
