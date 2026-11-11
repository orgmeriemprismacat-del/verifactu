<?php

declare(strict_types=1);

// Canonical discount workspace: the same DEV shell with apartats authority.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$renderBufferLevel = ob_get_level();

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new RuntimeException('Metode no permes', 405);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    // Entry visibility follows the current apartats ACL, not the menu HTML.
    // This check only opens the shell; business scopes remain independent.
    require_once dirname(__DIR__) . '/IntranetDiscountSectionAccess.php';
    [$sectionActor] = IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'READ');
    $sectionCanEdit = false;
    try {
        IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'WRITE');
        $sectionCanEdit = true;
    } catch (RuntimeException $denied) {
        if ($denied->getCode() !== 403) throw $denied;
    }
    $_SESSION['dev_seen_at'] = time();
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
    $actorScope = hash('sha256', $sectionActor);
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
    require_once dirname(__DIR__) . '/NoviceSecretaryRuntimeGate.php';
    // Consultation is available with READ even when the mutation circuit is OFF.
    $noviceAuthorized = true;
    $uc111ActorScope = hash('sha256', $sectionActor);
    $uc111CanEdit = $sectionCanEdit && NoviceSecretaryRuntimeGate::fromEnvironment();
    if (!is_string($_SESSION['csrf_validar_docent_novell'] ?? null)
        || preg_match('/^[a-f0-9]{64}$/D', $_SESSION['csrf_validar_docent_novell']) !== 1) {
        $_SESSION['csrf_validar_docent_novell'] = bin2hex(random_bytes(32));
    }
    $csrfNovice = $_SESSION['csrf_validar_docent_novell'];
    // Menu access is not a right to read sensitive cases or approve discounts.
    // Keep the page visible with no business data when no scope is granted.
    $noBusinessViews = !$uc116Authorized && !$uc019Authorized
        && !$uc116SecretaryAuthorized && !$uc020bSecretaryAuthorized
        && !$uc020bGrantOwnerAuthorized && !$noviceAuthorized;
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 503], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    $reason = $error->getMessage();
    error_log('INTRA_DISCOUNTS_ENTRY_FAILED code=' . $code . ' reason='
        . (preg_match('/^INTRA_DISCOUNTS_[A-Z_]+$/D', $reason) ? $reason : get_class($error)));
    echo match ($code) {
        401 => 'La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.',
        403 => 'No tens permís de consulta a l’apartat Validar descomptes. Revisa els rols de visualització a Gestionar accessos.',
        default => 'No es pot carregar la consulta de descomptes. Revisa el registre INTRA_DISCOUNTS_ENTRY_FAILED del servidor.',
    };
    return;
}

ob_start();
?>
<div class="discount-workspace">
<p class="discount-intro">Consulta les sol·licituds, revisa la documentació i registra cada resolució.</p>
<?php if (!$sectionCanEdit): ?>
<p class="discount-notice" role="status">Tens permís de consulta. Per registrar una resolució cal permís d’edició a aquest apartat.</p>
<?php endif; ?>
<?php if (!$uc019Authorized || !$uc116SecretaryAuthorized || !$uc020bSecretaryAuthorized || !$uc111CanEdit): ?>
<details class="discount-notice"><summary>Estat dels circuits de validació</summary>
<ul>
<li>Afiliació USOC: <?= $uc019Authorized ? 'disponible' : 'pendent de configuració del servei' ?>.</li>
<li>Cua de justificants: <?= $uc116SecretaryAuthorized ? 'disponible' : 'pendent de configuració del servei' ?>.</li>
<li>Tarifa documental: <?= $uc020bSecretaryAuthorized ? 'disponible' : 'pendent de configuració del servei' ?>.</li>
<li>Docent novell: consulta disponible; resolucions <?= $uc111CanEdit ? 'disponibles' : 'pendents de permís d’edició o configuració del servei' ?>.</li>
</ul></details>
<?php endif; ?>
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
<p><a href="/validar-descomptes-sensibles.php">Revisar justificants d’una matrícula i actualitzar-ne la tarifa</a></p>
<?php endif; ?>
<?php if ($uc116SecretaryAuthorized): ?>
<p><a href="/uc116-justificants.php">Consultar la cua de justificants i registrar-ne la decisió</a></p>
<?php endif; ?>
<p><small>Una sol·licitud WEB encara pendent de crear expedient SIF o sense document
confirmat en custòdia no es pot aprovar des d'aquestes pantalles.
Cada expedient requereix permisos individuals vigents al SIF.</small></p>
</section>
<?php endif; ?>
<?php if ($uc116Authorized): ?>
<p>Els descomptes documentals històrics de tipus 5–8 es consulten més avall. Aquesta pantalla no els aprova automàticament.</p>
<section aria-labelledby="uc116-historic-title">
<h2 id="uc116-historic-title">Històric de descomptes documentals</h2>
<p>Consulta el tipus de descompte i l’estat registrat de cada matrícula. La revisió dels justificants es fa a l’apartat de Secretaria.</p>
<button id="uc116-historic-refresh" type="button">Actualitzar històric</button>
<ul id="uc116-historic-list"></ul>
<button id="uc116-historic-next" type="button" hidden>Veure anteriors</button>
<output id="uc116-historic-status" role="status" aria-live="polite"></output>
</section>
<?php endif; ?>
<?php if ($noviceAuthorized): ?>
<section id="uc111-secretaria" aria-labelledby="uc111-titol"
    data-actor-scope="<?= htmlspecialchars($uc111ActorScope, ENT_QUOTES, 'UTF-8') ?>"
    data-can-write="<?= $uc111CanEdit ? '1' : '0' ?>">
<h2 id="uc111-titol">Docents novells · JASOM</h2>
<p>Consulta les sol·licituds de recent titulació i registra la resolució després de revisar-ne la documentació.</p>
<p><small>Revisa la titulació al circuit autoritzat abans de decidir. Aquesta cua mostra les sol·licituds i el seu estat; no inclou el visor de titulacions.</small></p>
<button type="button" id="uc111-carregar">Actualitzar pendents</button>
<button type="button" id="uc111-seguents" hidden>Veure següents</button>
<output id="uc111-cua-estat" role="status" aria-live="polite"></output>
<ul id="uc111-cua"></ul>
<ul id="uc111-reintents" aria-label="Decisions pendents de confirmació" hidden></ul>
<form id="uc111-consulta">
<label for="uc111-id">Identificador de la inscripció</label>
<input id="uc111-id" type="number" min="1" max="2147483647" step="1" inputmode="numeric" required>
<button type="submit">Consultar</button>
</form>
<output id="uc111-resum" role="status" aria-live="polite"></output>
<div id="uc111-decisio" hidden>
<label for="uc111-sentit">Resolució de la titulació</label>
<select id="uc111-sentit">
<option value="">Selecciona una resolució</option>
<option value="1">Aprovar la condició de docent novell</option>
<option value="0">Denegar la condició de docent novell</option>
</select>
<label><input id="uc111-acreditacio" type="checkbox"> He revisat la documentació de la titulació d’aquesta persona.</label>
<button type="button" id="uc111-confirmar">Registrar decisió</button>
</div>
<output id="uc111-missatge" role="status" aria-live="polite"></output>
</section>
<?php endif; ?>
<?php if ($uc019Authorized): ?>
<h2>Afiliació USOC · Secretaria</h2>
<p>Consulta les inscripcions i, si tens permís d'edició a l'apartat, confirma l'afiliació comunicada per FEUSOC. L'acceptació no genera cap cobrament ni factura per si mateixa.</p>
<?php if (!$uc019CanEdit): ?><p><small>Mode consulta: cal permís d’edició per registrar una resolució.</small></p><?php endif; ?>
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
<div><button type="button" id="uc019-confirmar">Registrar decisió</button></div>
<output id="uc019-missatge" role="status" aria-live="polite"></output>
</section>
<p><small>Un cop completada la resolució, l’avís queda pendent del servei de notificacions. Registrar la decisió no confirma que el correu s’hagi enviat.</small></p>
<?php endif; ?>
</div>
<?php
$content = (string) ob_get_clean();
try {
    require_once dirname(__DIR__) . '/IntranetDevHome.php';
    require_once dirname(__DIR__) . '/IntranetDevAccess.php';
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('INTRA_DISCOUNTS_SESSION_REQUIRED', 401);
    }
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render($reader, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">',
            null, ['route'=>IntranetDiscountSectionAccess::ROUTE, 'content'=>$content]);
    } finally {
        try { $reader->desconectarBD(); } catch (Throwable $ignored) {}
    }
    IntranetDevAccess::renderDiscountPortal($shell, [
        'actor_scope'=>$actorScope, 'can_write'=>$uc019CanEdit,
        'csrf_summary'=>$csrfUc116DiscountSummary, 'csrf_usoc'=>$csrfToken,
        'csrf_novice'=>$_SESSION['csrf_validar_docent_novell'],
        'summary'=>$uc116Authorized, 'usoc'=>$uc019Authorized, 'novice'=>$noviceAuthorized,
    ]);
} catch (Throwable $error) {
    while (ob_get_level() > $renderBufferLevel) ob_end_clean();
    error_log('INTRA_DISCOUNTS_SHELL_FAILED: ' . get_class($error));
    http_response_code(in_array((int)$error->getCode(), [401,403], true) ? (int)$error->getCode() : 503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot carregar l’apartat de descomptes. Revisa el registre INTRA_DISCOUNTS_SHELL_FAILED del servidor.';
}

