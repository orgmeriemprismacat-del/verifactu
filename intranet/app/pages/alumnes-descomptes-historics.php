<?php
declare(strict_types=1);
// Read-only legacy discount validation queue; separate from UC019 FEUSOC and
// UC116 private documentary review. An old WEB row is not a SIF proof.
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
try {
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2) . '/app/UC116DiscountSummaryAccess.php';
    UC116DiscountSummaryAccess::actor((bool) ($configOk ?? false), '/alumnes/validar-descomptes/');
    $csrf = UC116DiscountSummaryAccess::csrfToken();
} catch (Throwable $error) {
    http_response_code(in_array((int) $error->getCode(),[401,403,503],true)?(int)$error->getCode():503);
    echo 'Consulta de descomptes no autoritzada o no disponible.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token-uc116-discount-summary" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
<title>Validació de descomptes · Històric WEB</title>
</head><body style="max-width:850px;margin:2rem auto;font:1rem system-ui;line-height:1.5;padding:0 1rem">
<main>
<h1>Descomptes documentals · Consulta i històric</h1>
<p>Inscripcions amb categories documentals 5–8, incloses les anteriors al SIF. Mostra el tipus i l'estat registrats al WEB, sense pressupossar un expedient documental nou ni modificar cap validació.</p>
<button id="uc116-historic-refresh" type="button">Actualitzar</button>
<ul id="uc116-historic-list" aria-label="Inscripcions amb descomptes documentals"></ul>
<button id="uc116-historic-next" type="button" hidden>Veure anteriors</button>
<p id="uc116-historic-status" role="status" aria-live="polite"></p>
<p><small>Per consultar o decidir sobre justificants privats recents, Secretaria utilitza el circuit UC-116 específic amb grants per expedient. Aquesta pàgina no autoritza decisions, pagaments ni accés a documents.</small></p>
</main><script defer src="/js/uc116-descompte-consulta.js"></script></body></html>

