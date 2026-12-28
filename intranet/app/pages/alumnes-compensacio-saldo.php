<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/Uc002PaymentAccess.php';
require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('Mètode no permès', 405);
    Uc002PaymentAccess::open(true);
    $csrf = IntranetMutationCsrf::token('uc029a_compensation');
    $timezone = new DateTimeZone((string) (getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'));
    $today = (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 503], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot obrir la pantalla de compensació.';
    return;
}
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'");
?>
<!doctype html>
<html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="uc029a-csrf" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
<title>Aplicar saldo | Intranet</title>
<link rel="stylesheet" href="/css/uc029a-compensacio.css">
<script src="/js/uc029a-compensacio.js" defer></script>
</head><body><main>
<h1>Aplicar saldo a una factura</h1>
<p>Consulta el saldo i la factura, revisa el titular i confirma l’import que vols compensar.</p>
<p id="uc029a-notice" role="status" aria-live="polite">Comprovant ordres pendents…</p>
<form id="uc029a-form">
<fieldset id="uc029a-fields" disabled><legend>Dades de la compensació</legend>
<label>Identificador del saldo <input name="uuid_credit" required maxlength="36" autocomplete="off"></label>
<label>Identificador de la factura <input name="uuid_factura" required maxlength="36" autocomplete="off"></label>
<label>Import (€) <input name="amount" required inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" autocomplete="off"></label>
<label>Data del moviment <input name="movement_date" type="date" value="<?= $today ?>" max="<?= $today ?>" required></label>
<label>Matrícula beneficiària <input name="target_enrollment_id" inputmode="numeric" pattern="[1-9][0-9]*" autocomplete="off"></label>
<label>Línia fiscal independent (ID) <input name="target_invoice_line_id" inputmode="numeric" pattern="[1-9][0-9]*" autocomplete="off"></label>
<p>Indica una matrícula o una línia fiscal lliure, no totes dues. Per a la quota USOC de l’entitat deixa la matrícula en blanc.</p>
<label>Observacions <textarea name="notes" maxlength="4000"></textarea></label>
<button type="submit">Revisar compensació</button>
</fieldset></form>
<section id="uc029a-review" hidden aria-labelledby="uc029a-review-title">
<h2 id="uc029a-review-title">Revisió de l’ordre</h2>
<dl id="uc029a-summary"></dl>
<p id="uc029a-old-credit" hidden>Aquest saldo té una revisió pendent. Comprova el titular, l’origen i els moviments previs abans de continuar.</p>
<label id="uc029a-ack-label"><input id="uc029a-ack" type="checkbox">He revisat el titular, l’origen, el destí i l’import, i autoritzo aquesta compensació.</label>
<button id="uc029a-confirm" type="button" disabled>Confirmar compensació</button>
<button id="uc029a-resume" type="button" hidden>Comprovar i reprendre la mateixa ordre</button>
<button id="uc029a-reset" type="button">Tornar a les dades</button>
<p id="uc029a-result"></p>
</section>
</main></body></html>
