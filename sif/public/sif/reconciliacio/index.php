<?php

declare(strict_types=1);
require dirname(__DIR__, 3) . '/src/autoload.php';
use Prisma\Sif\Http\IncidentPanelSession;
$config = require dirname(__DIR__, 3) . '/config/sif.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
$session = new IncidentPanelSession($config['panel']['session_name'] ?? 'SIFPANELSESSID');
$session->start();
try {
    $actor = $session->actor();
    if ((int) ($actor['authenticated_at'] ?? 0) < time() - 1800) throw new RuntimeException();
    $csrf = $session->csrfToken();
    $normalize = static fn($role): string => strtoupper(trim((string) $role));
    $canManage = array_intersect(array_map($normalize, $actor['roles']),
        array_map($normalize, $config['legacy_reconciliation']['manage_roles'] ?? [])) !== [];
} catch (Throwable) {
    http_response_code(401);
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Conciliació SIF</title><p>Cal obrir el panell des de la intranet. <a href="../incidencies/">Accés al panell SIF</a></p></html>';
    return;
}
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Conciliació SIF i llegat | PrisMa</title><link rel="stylesheet" href="../incidencies/style.css"><script src="./app.js" defer></script></head>
<body><header class="topbar"><strong>SIF PrisMa / Conciliació</strong><a href="../incidencies/">Incidències</a></header>
<main class="shell" id="reconciliation-app" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" data-can-manage="<?= $canManage ? '1' : '0' ?>">
<section class="panel"><h1>Conciliar SIF amb el llegat</h1>
<p>Compara les inscripcions i revisa les divergències. Cada tancament comprova de nou les dues fonts.</p>
<form id="comparison"><label>IDs d’inscripció, separats per comes <input name="ids" required pattern="[0-9, ]+" maxlength="5500"></label>
<label>Motiu <input name="reason" required maxlength="80" value="LEGACY_RECONCILIATION"></label>
<button type="submit" class="button">Previsualitzar</button><button type="button" id="compare" class="button primary" <?= $canManage ? '' : 'hidden' ?> disabled>Confirmar comparació</button></form>
<div id="preview" aria-live="polite"></div></section>
<p id="message" role="status" aria-live="polite"></p>
<section class="panel"><h2>Últimes comparacions</h2><button type="button" id="refresh" class="button">Actualitzar</button><div id="runs"></div></section>
<section class="panel" id="recovery" hidden><h2>Resolució pendent de resposta</h2><button type="button" id="retry-command" class="button">Comprovar o reintentar l’última resolució</button><p>Es reutilitza el comandament original.</p></section>
<section class="panel"><h2>Divergències del lot</h2><p>Els conflictes d’origen i diners s’investiguen al cas corresponent. «Verificar correcció» només tanca la causa que ja no apareix.</p><div id="items"></div></section>
</main></body></html>
