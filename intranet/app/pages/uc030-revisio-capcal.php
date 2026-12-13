<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__, 2) . '/app/Uc030RejectedHeadAccess.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Page requires GET', 405);
    }
    if ($_GET !== []) throw new InvalidArgumentException('Query parameters not accepted', 422);
    [$actor, $roles, $csrf] = Uc030RejectedHeadAccess::authorize(false);
    foreach (['js/uc030-revisio-capcal.js', 'ajax/alumnes/uc030-revisio-capcal.php'] as $asset) {
        if (!is_file(dirname(__DIR__, 2) . '/' . ((str_starts_with($asset, 'js/') || str_starts_with($asset, 'ajax/')) ? 'public/' . $asset : 'app/' . $asset))) throw new RuntimeException('Review asset unavailable', 503);
    }
    // Partition recovery storage by authenticated actor; never trust browser actor fields.
    $actorContext = hash('sha256', 'uc030-head-review|' . $actor);
} catch (Throwable $error) {
    [$status, $result] = Uc030RejectedHeadAccess::error($error);
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $result['error'];
    return;
}
header('Content-Type: text/html; charset=utf-8');
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><!doctype html>
<html lang="ca">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Revisar la continuació d’un capçal rebutjat · PrisMa</title>
<link rel="stylesheet" href="/css/invoice-treatment-review.css">
<script src="/js/uc030-revisio-capcal.js" defer></script><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main id="uc030-head-review" class="invoice-treatment-review" data-csrf="<?= $escape($csrf) ?>" data-actor-context="<?= $escape($actorContext) ?>">
<a href="/alumnes/factura/">← Consulta de factures</a>
<h1>Revisar la continuació d’un capçal rebutjat</h1>
<p>Aquesta acció registra una revisió humana separada de l’aprovació fiscal. L’anul·lació successora ha d’estar creada i aprovada amb la modalitat de rebuig previ.</p>
<p><a href="/uc075-registre-anullacio.php">Preparar o consultar el registre d’anul·lació</a></p>
<p>El registre rebutjat i la seva incidència es conserven. Registrar la revisió no envia res a l’AEAT ni allibera un HOLD global.</p>
<p id="uc030-status" role="status" aria-live="polite"></p>
<button id="uc030-discover" type="button">Localitza i previsualitza</button>
<p>Localitza el capçal actual i l’anul·lació aprovada que li correspon. Les referències es recuperen del SIF; no cal obtenir identificadors de la base de dades.</p>
<form id="uc030-identities" autocomplete="off">
<label for="uc030-head">Identificador de cua del capçal rebutjat</label>
<input id="uc030-head" name="head_queue_id" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="16" required>
<label for="uc030-successor">Identificador de cua de l’anul·lació successora</label>
<input id="uc030-successor" name="successor_queue_id" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="16" required>
<label for="uc030-attempt">UUID de l’últim intent rebutjat</label>
<input id="uc030-attempt" name="attempt_uuid" type="text" minlength="36" maxlength="36" required spellcheck="false">
<button id="uc030-preview" type="submit">Consultar les proves per revisar</button>
<button id="uc030-status-head" type="button">Consultar la revisió del capçal</button>
<p>Per recuperar una revisió des d’una altra sessió, n’hi ha prou amb l’identificador del capçal i el botó de consulta.</p>
</form>
<section id="uc030-review" hidden aria-label="Revisió de la continuació">
<h2>Referències i evidència comprovades</h2><dl id="uc030-summary"></dl>
<label for="uc030-reason">Motiu de la revisió</label>
<textarea id="uc030-reason" minlength="12" maxlength="2000" rows="4" required></textarea>
<label><input id="uc030-confirmed" type="checkbox"> He revisat el rebuig, l’anul·lació aprovada i les referències mostrades. Confirmo el registre d’aquesta revisió.</label>
<button id="uc030-confirm" type="button">Registra revisió</button>
<button id="uc030-refresh" type="button">Consultar el resultat de la mateixa revisió</button>
<button id="uc030-reset" type="button">Consultar un altre capçal</button>
<label for="uc030-recovery">Referències de recuperació</label>
<textarea id="uc030-recovery" readonly rows="3" spellcheck="false"></textarea>
</section>
<p>El capçal físic i el capçal efectiu poden ser diferents després d’una revisió. La cua i el diagnòstic general comparteixen el capçal efectiu i conserven els rebutjos i les incidències històriques. Aquesta pantalla mostra una observació, no una autorització global d’enviament.</p>
<noscript>Cal JavaScript per consultar les proves i registrar aquesta revisió.</noscript>
</main></body></html>
