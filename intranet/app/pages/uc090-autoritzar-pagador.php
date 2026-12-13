<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__, 2) . '/app/UC090SecretaryPayerAccess.php';
    UC090SecretaryPayerAccess::enabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new RuntimeException('UC090_METHOD_NOT_ALLOWED',405);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    UC090SecretaryPayerAccess::actor((bool)($configOk ?? false));
    $csrf=UC090SecretaryPayerAccess::csrf();
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'L’autorització del pagador no està disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc090-payer-admin-csrf" content="<?= htmlspecialchars($csrf,ENT_QUOTES,'UTF-8') ?>">
<title>UC-090 · Autoritzar la resposta del pagador</title>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body>
<main>
<h1>Verificar qui pot respondre a l’elecció</h1>
<p>Requereix un expedient amb superàvit verificat i una identitat UC-102/126 ja verificada. Un permís de descàrrega de factures no dona dret a decidir sobre diners.</p>
<p><label>Referència del cas <input id="m-case" maxlength="100" spellcheck="false"></label></p>
<p><label>UUID estable del mandat (conserveu-lo per als reintents) <input id="m-id" maxlength="36" spellcheck="false"></label></p>
<p><label>Identificador de vinculació d’identitat verificada <input id="m-binding" maxlength="120" spellcheck="false"></label></p>
<p><label>Correu verificat del pagador o representant <input id="m-email" type="email" maxlength="254" autocomplete="off"></label></p>
<p><label>Vigència en segons (entre 60 i 604800) <input id="m-ttl" type="number" min="60" max="604800" value="86400"></label></p>
<p><label>Prova privada d’identitat, representació i contacte (PDF/PNG/JPEG, màxim 2 MiB)
<input id="m-file" type="file" accept="application/pdf,image/png,image/jpeg"></label></p>
<p><label>Conclusió de la revisió per a aquest expedient
<textarea id="m-statement" rows="6" cols="80" minlength="30" maxlength="2000"></textarea></label></p>
<p><label><input id="m-confirm" type="checkbox">
He revisat la prova i la vinculació amb el pagador acreditat d’aquest import. Autoritzo aquesta persona a respondre; no escull cap opció en nom seu.</label></p>
<button type="button" id="m-authorize">Registrar mandat verificat</button>
<button type="button" id="m-status">Consultar resultat del mandat</button>
<button type="button" id="m-revoke">Revocar el mandat indicat</button>
<p id="m-message" role="status" aria-live="polite"></p>
<p>La revocació requereix la confirmació expressa de la casella. No esborra consentiments ni moviments ja registrats; n’impedeix nous usos. Davant d’una resposta incerta, consulteu l’estat abans de repetir.</p>
<p><a href="uc090-correccio-fiscal.php">Tornar a la correcció i conciliació</a></p>
</main>
<script defer src="/js/uc090-autoritzar-pagador.js"></script>
</body></html>
