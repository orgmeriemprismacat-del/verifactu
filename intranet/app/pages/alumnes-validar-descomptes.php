<?php

declare(strict_types=1);

// Minimal canonical UC-019 page; the generic mostrarMain dispatcher is for
// UC-001 only. No legacy Intranet.php or copied production host URLs.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new RuntimeException('Metode no permes', 405);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    // Entry visibility follows the current apartats ACL, not the menu HTML.
    // This check only opens the shell; business scopes remain independent.
    require_once dirname(__DIR__) . '/IntranetDiscountSectionAccess.php';
    IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'READ');
    // The menu's apartats permissions are the only staff-role source. READ
    // controls metadata and WRITE controls actions; SIF keeps per-case grants.
    $uc116Authorized = false;
    $csrfUc116DiscountSummary = '';
    try {
        require_once dirname(__DIR__, 2) . '/app/UC116DiscountSummaryAccess.php';
        UC116DiscountSummaryAccess::actor((bool) ($configOk ?? false), '/alumnes/validar-descomptes/');
        $csrfUc116DiscountSummary = UC116DiscountSummaryAccess::csrfToken();
        $uc116Authorized = true;
    } catch (Throwable $ignored) {
        // Metadata view stays hidden; UC019 authority is evaluated separately.
    }
    $uc019Authorized = false;
    $uc019CanEdit = false;
    $csrfToken = '';
    $actorScope = '';
    try {
        require_once dirname(__DIR__, 2) . '/app/UC019SecretaryAccess.php';
        UC019SecretaryAccess::assertEnabled();
        [$actorId] = UC019SecretaryAccess::actor((bool) ($configOk ?? false));
        if (!isset($_SESSION['csrf_validar_descomptes'])
            || !is_string($_SESSION['csrf_validar_descomptes'])
            || preg_match('/^[a-f0-9]{64}$/D', $_SESSION['csrf_validar_descomptes']) !== 1) {
            $_SESSION['csrf_validar_descomptes'] = bin2hex(random_bytes(32));
        }
        $csrfToken = $_SESSION['csrf_validar_descomptes'];
        $actorScope = hash('sha256', $actorId);
        $uc019Authorized = true;
        try {
            UC019SecretaryAccess::actor((bool) ($configOk ?? false), 'WRITE');
            $uc019CanEdit = true;
        } catch (Throwable $ignored) {
            // READ permits consulting the queue without approving it.
        }
    } catch (Throwable $ignored) {
        // USOC decision controls remain hidden; no authorization fallback.
    }
    // Documentary decisions and fee projection are separate privileges from
    // the metadata-only UC116 view and from the UC019 affiliation workflow.
    $uc116SecretaryAuthorized = false;
    try {
        require_once dirname(__DIR__, 2) . '/app/UC116SecretaryAccess.php';
        UC116SecretaryAccess::assertEnabled();
        UC116SecretaryAccess::actor((bool) ($configOk ?? false));
        $uc116SecretaryAuthorized = true;
    } catch (Throwable $ignored) {
        // No documentary access is granted by possessing metadata permissions.
    }
    $uc020bSecretaryAuthorized = false;
    try {
        require_once dirname(__DIR__, 2) . '/app/UC020bSecretaryEvidenceGate.php';
        UC020bSecretaryEvidenceGate::assertEnabled();
        UC020bSecretaryEvidenceGate::pageActor((bool) ($configOk ?? false));
        $uc020bSecretaryAuthorized = true;
    } catch (Throwable $ignored) {
        // Current apartats roles control the section; SIF grants control a case.
        // each operation also requires its own SIF revocable per-case grant.
    }
    $uc020bGrantOwnerAuthorized = false;
    try {
        require_once dirname(__DIR__, 2) . '/app/UC020bGrantOwnerAccess.php';
        UC020bGrantOwnerAccess::actor((bool) ($configOk ?? false));
        $uc020bGrantOwnerAuthorized = true;
    } catch (Throwable $ignored) {
        // Owner rights are independent of secretary evidence and USOC rights.
    }
    // Menu access is not a right to read sensitive cases or approve discounts.
    // Keep the page visible with no business data when no scope is granted.
    $noBusinessViews = !$uc116Authorized && !$uc019Authorized
        && !$uc116SecretaryAuthorized && !$uc020bSecretaryAuthorized
        && !$uc020bGrantOwnerAuthorized;
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 503], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Consulta de descomptes no disponible o no autoritzada.';
    return;
}

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<?php if ($uc116Authorized): ?>
<meta name="csrf-token-uc116-discount-summary" content="<?= htmlspecialchars($csrfUc116DiscountSummary, ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token-validar-descomptes" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
<title>Validació de descomptes · Intranet</title>
<style>
:root { font-family: system-ui, sans-serif; color-scheme: light; }
body { max-width: 790px; margin: 2rem auto; padding: 0 1rem; line-height: 1.45; }
label { display: block; margin: 0.7rem 0 0.3rem; }
input, select, button { padding: .65rem; font: inherit; }
input[type=number] { width: 13rem; max-width: 100%; }
button { margin: .8rem .5rem .8rem 0; cursor: pointer; }
button:disabled { opacity: .5; cursor: not-allowed; }
section { padding: 1rem; border: 1px solid #999; border-radius: .5rem; margin: 1rem 0; }
output { display: block; white-space: pre-wrap; min-height: 2rem; }
.error { color: #a11919; }
small { color: #444; }
</style>
</head>
<body data-uc019-actor="<?= htmlspecialchars($actorScope, ENT_QUOTES, 'UTF-8') ?>" data-uc019-can-write="<?= $uc019CanEdit ? '1' : '0' ?>">
<main>
<h1>Validació de descomptes</h1>
<?php if ($noBusinessViews): ?>
<section aria-labelledby="descomptes-no-disponibles">
<h2 id="descomptes-no-disponibles">Funcionalitats no disponibles</h2>
<p>Tens accés a aquest apartat de la intranet, però actualment no hi ha cap funció de consulta o validació habilitada per als teus permisos i la configuració d'aquest entorn.</p>
<p><small>L'accés al menú no autoritza consultar descomptes sensibles, obrir justificants ni aprovar una matrícula. Secretaria o l'administració de rols poden revisar els permisos corresponents.</small></p>
</section>
<?php endif; ?>
<?php if ($uc020bGrantOwnerAuthorized): ?>
<section aria-labelledby="administrar-permisos-documentals">
<h2 id="administrar-permisos-documentals">Administració de permisos documentals</h2>
<p>Els permisos de lectura, decisió i projecció es concedeixen i revoquen
per persona i per expedient. Tenir accés al menú no concedeix aquests permisos.</p>
<p><a href="/administrar-descomptes-sensibles.php">Gestionar permisos de justificants</a></p>
</section>
<?php endif; ?>
<?php if ($uc116SecretaryAuthorized || $uc020bSecretaryAuthorized): ?>
<section aria-labelledby="revisio-documental">
<h2 id="revisio-documental">Revisió de justificants · Secretaria</h2>
<p>Els descomptes documentals de tipus 5–8 requereixen revisió manual i,
quan pertoqui, projecció de la tarifa a la matrícula original. La decisió
no crea cap cobrament ni factura i no exigeix una nova acceptació del preu.</p>
<?php if ($uc020bSecretaryAuthorized): ?>
<p><a href="/validar-descomptes-sensibles.php">Revisar expedient documental d'una matrícula i completar la projecció de tarifa</a></p>
<?php endif; ?>
<?php if ($uc116SecretaryAuthorized): ?>
<p><a href="/uc116-justificants.php">Consultar la cua de justificants UC116 i registrar-ne la decisió</a></p>
<?php endif; ?>
<p><small>Una sol·licitud WEB encara pendent de crear expedient SIF o sense document
confirmat en custòdia no es pot aprovar des d'aquestes pantalles.
Cada expedient requereix permisos individuals vigents al SIF.</small></p>
</section>
<?php endif; ?>
<?php if ($uc116Authorized): ?>
<p>Els descomptes documentals històrics de tipus 5–8 es consulten més avall. Aquesta pantalla no els aprova automàticament.</p>
<section aria-labelledby="uc116-historic-title">
<h2 id="uc116-historic-title">Descomptes documentals històrics · consulta WEB</h2>
<p>Visualització del tipus de descompte i estat de la matrícula, també si no disposa d'un expedient UC116_DOC. La revisió de justificants privats continua al circuit restringit de Secretaria.</p>
<button id="uc116-historic-refresh" type="button">Actualitzar històric</button>
<ul id="uc116-historic-list"></ul>
<button id="uc116-historic-next" type="button" hidden>Veure anteriors</button>
<output id="uc116-historic-status" role="status" aria-live="polite"></output>
</section>
<?php endif; ?>
<?php if ($uc019Authorized): ?>
<h2>Afiliació USOC · Secretaria</h2>
<p>Consulta les inscripcions i, si tens permís d'edició a l'apartat, confirma l'afiliació comunicada per FEUSOC. L'acceptació no genera cap cobrament ni factura per si mateixa.</p>
<?php if (!$uc019CanEdit): ?><p><small>Mode consulta: el teu rol no està inclòs a ROLS_EDITAR d'aquest apartat.</small></p><?php endif; ?>
<section aria-labelledby="uc019-cua-titol">
<h2 id="uc019-cua-titol">Inscripcions pendents</h2>
<button type="button" id="uc019-carregar">Actualitzar pendents</button>
<button type="button" id="uc019-seguents" hidden>Veure següents</button>
<output id="uc019-cua-estat" role="status" aria-live="polite"></output>
<ul id="uc019-cua"></ul>
</section>
<section>
<form id="uc019-consulta">
<label for="uc019-id">Identificador de la inscripció WEB</label>
<input id="uc019-id" type="number" min="1" step="1" required inputmode="numeric">
<button type="submit">Consultar estat</button>
</form>
<output id="uc019-resultat" role="status" aria-live="polite"></output>
<button type="button" id="uc019-acces" hidden>Generar enllaç segur de matrícula (24 h)</button>
<a id="uc019-enllac" hidden rel="noreferrer noopener" target="_blank">Obrir matrícula i pagament</a>
</section>
<section id="uc019-decisio" hidden>
<h2>Decisió de secretaria</h2>
<p id="uc019-resum"></p>
<label for="uc019-sentit">Resolució segons la confirmació de FEUSOC</label>
<select id="uc019-sentit">
<option value="1">Aprovar afiliació</option>
<option value="0">Denegar afiliació</option>
</select>
<label><input type="checkbox" id="uc019-acreditacio"> He revisat la resposta de FEUSOC per aquesta inscripció.</label>
<small>Els reintents conserven el mateix identificador. Una decisió acceptada o denegada no s'inverteix automàticament: qualsevol rectificació requereix un procediment separat.</small>
<div><button type="button" id="uc019-confirmar">Registrar decisió al WEB i SIF</button></div>
<output id="uc019-missatge" role="status" aria-live="polite"></output>
</section>
<p><small>Els avisos, enllaços de pagament i documents tenen circuits separats. No s'envia cap correu automàtic des d'aquesta pantalla.</small></p>
<?php endif; ?>
</main>
<?php if ($uc019Authorized): ?>
<script defer src="/js/uc019-secretaria.js"></script>
<?php endif; ?>
<?php if ($uc116Authorized): ?>
<script defer src="/js/uc116-descompte-consulta.js"></script>
<?php endif; ?>
</body>
</html>
