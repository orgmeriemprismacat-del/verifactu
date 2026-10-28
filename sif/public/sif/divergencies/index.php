<?php

declare(strict_types=1);

use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\LegacyDivergencePanel;

require dirname(__DIR__, 3) . '/src/autoload.php';
$config = require dirname(__DIR__, 3) . '/config/sif.php';
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

$session = new IncidentPanelSession($config['panel']['session_name'] ?? 'SIFPANELSESSID');
$session->start();
try {
    // The shared boundary checks environment, session age and configured roles.
    $actor = LegacyDivergencePanel::authorize($config, $session);
    $capabilities = LegacyDivergencePanel::capabilities($config, $actor);
    if (empty($capabilities['read'])) throw new RuntimeException('Read role required', 403);
    $csrf = $session->csrfToken();
    $recoveryKey = 'uc053-command-' . hash('sha256', (string) ($config['env'] ?? '') . ':' . trim($actor['actor_id']));
} catch (Throwable $error) {
    http_response_code(in_array($error->getCode(), [401, 403], true) ? $error->getCode() : 503);
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Divergències SIF | PrisMa</title><p>No es pot accedir al panell. Obre’l des de la intranet amb una sessió autoritzada. '
        . '<a href="../incidencies/">Accés al panell SIF</a></p></html>';
    return;
}
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Investigar divergències | PrisMa</title>
    <link rel="stylesheet" href="../incidencies/style.css">
    <script src="./app.js" defer></script>
</head>
<body>
<header class="topbar">
    <strong>SIF PrisMa / Divergències</strong>
    <nav class="repair-links" aria-label="Gestió SIF">
        <a href="../reconciliacio/">Nova comparació</a>
        <a href="../incidencies/">Gestionar incidències</a>
    </nav>
</header>
<main class="shell" id="divergence-app"
      data-csrf="<?= $escape($csrf) ?>"
      data-recovery-key="<?= $escape($recoveryKey) ?>"
      data-can-manage="<?= !empty($capabilities['manage']) ? '1' : '0' ?>"
      data-can-refer="<?= !empty($capabilities['refer']) ? '1' : '0' ?>">
    <section class="hero">
        <div><h1>Investigar divergències</h1>
            <p>Revisa la prova conservada, contrasta la situació actual i decideix el següent pas.</p></div>
    </section>
    <p id="message" class="alert hidden" role="status" aria-live="polite"></p>
    <section id="recovery" class="panel" hidden aria-labelledby="recovery-title">
        <h2 id="recovery-title">Acció pendent de confirmació</h2>
        <p id="recovery-description"></p>
        <p>Reintenta la mateixa acció per comprovar-ne el resultat. La informació es conserva en aquesta pestanya.</p>
        <button type="button" id="retry-command" class="button">Reprendre l’acció</button>
        <button type="button" id="archive-command" class="button ghost" hidden>Conservar intent i tornar a revisar</button>
        <p id="archive-explanation" hidden>El servei ha rebutjat aquest intent. Conservar-lo no confirma cap correcció: cal tornar a llegir la situació abans d’una nova acció.</p>
    </section>
    <section id="archived-commands" class="panel" hidden aria-labelledby="archive-title">
        <h2 id="archive-title">Intents conservats</h2>
        <p>Aquests intents continuen disponibles per recuperar-los. Conservar-los no resol la divergència ni confirma cap correcció.</p>
        <div id="archive-items"></div>
    </section>
    <section class="panel" aria-labelledby="review-title">
        <h2 id="review-title">Obrir una divergència</h2>
        <form id="review-form" class="filters">
            <label>UUID de la divergència
                <input name="uuid_item" id="uuid-item" required maxlength="36" autocomplete="off"
                       pattern="[A-Fa-f0-9]{8}(-[A-Fa-f0-9]{4}){3}-[A-Fa-f0-9]{12}">
            </label>
            <label>Motiu de la revisió
                <input name="reason" id="review-reason" value="LEGACY_INVESTIGATION" required maxlength="80"
                       pattern="[A-Za-z0-9_.:\-]+" aria-describedby="reason-help">
            </label>
            <button type="submit" id="investigate" class="button primary">Investigar</button>
        </form>
        <p id="reason-help">Indica un motiu breu, amb lletres, xifres, punts, guions o dos punts.</p>
    </section>
    <section class="panel" aria-labelledby="runs-title">
        <div class="panel-head"><h2 id="runs-title">Comparacions recents</h2>
            <button type="button" id="refresh-runs" class="button ghost">Actualitzar</button></div>
        <div class="table-wrap"><table><thead><tr><th>Data</th><th>Comparació</th><th>Estat</th><th>Consulta</th></tr></thead>
            <tbody id="runs"></tbody></table></div>
    </section>
    <section class="panel" aria-labelledby="items-title">
        <h2 id="items-title">Divergències de la comparació</h2>
        <p id="selected-run">Selecciona una comparació per veure’n les divergències.</p>
        <div class="table-wrap"><table><thead><tr><th>Origen</th><th>Diagnòstic</th><th>Estat</th><th>Consulta</th></tr></thead>
            <tbody id="items"></tbody></table></div>
    </section>
    <section id="investigation" hidden aria-labelledby="investigation-title">
        <div class="panel">
            <h2 id="investigation-title">Revisió de la divergència</h2>
            <p id="review-summary"></p>
            <h3 id="guidance-title"></h3><p id="guidance-description"></p>
        </div>
        <div class="actions-grid">
            <section class="panel" aria-labelledby="frozen-title">
                <h3 id="frozen-title">Prova conservada</h3><p id="capture-window"></p>
                <div id="frozen-evidence"></div>
            </section>
            <section class="panel" aria-labelledby="current-title">
                <h3 id="current-title">Situació actual</h3><div id="current-evidence"></div>
            </section>
        </div>
        <section class="panel" id="resolution-actions" <?= empty($capabilities['manage']) ? 'hidden' : '' ?> aria-labelledby="resolution-title">
            <h3 id="resolution-title">Verificar la correcció</h3>
            <p>El tancament comprova de nou la situació actual. Si la divergència continua, quedarà pendent.</p>
            <div class="repair-actions">
                <button type="button" id="verify" class="button primary" disabled>Verificar i resoldre</button>
                <button type="button" id="sync-summary" class="button" disabled hidden>Recuperar el resum i verificar</button>
            </div>
        </section>
        <section class="panel" id="referral-actions" <?= empty($capabilities['refer']) ? 'hidden' : '' ?> aria-labelledby="referral-title">
            <h3 id="referral-title">Derivar la revisió</h3>
            <p>Obre una incidència per a la gestió indicada. La divergència continuarà pendent fins que se’n verifiqui la correcció.</p>
            <form id="referral-form" class="action-card">
                <label for="destination">Gestió de destinació</label><select id="destination" name="destination" required></select>
                <label for="external-reference">Referència de seguiment, si en disposes</label>
                <input id="external-reference" name="external_reference" maxlength="120" pattern="[A-Za-z0-9_.:\-]+" autocomplete="off">
                <p>Aquesta referència queda declarada per qui fa la revisió; cal comprovar-la en la gestió corresponent.</p>
                <label><input id="confirm-referral" type="checkbox" required> Confirmo la derivació amb la destinació i la referència indicades.</label>
                <button type="submit" id="refer" class="button" disabled>Crear la derivació</button>
            </form>
        </section>
        <section class="panel" aria-labelledby="history-title">
            <h3 id="history-title">Historial de la divergència</h3>
            <div class="table-wrap"><table><thead><tr><th>Data</th><th>Acció</th><th>Resultat</th><th>Seguiment</th></tr></thead>
                <tbody id="history"></tbody></table></div>
            <p id="history-more" hidden>Es mostren les 50 entrades més recents. Consulta la gestió d’incidències per continuar el seguiment.</p>
        </section>
    </section>
    <noscript><p class="alert">Cal activar JavaScript per consultar i gestionar les divergències.</p></noscript>
</main>
</body>
</html>
