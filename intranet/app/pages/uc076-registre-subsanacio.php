<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new RuntimeException('Mètode no admès', 405);
    }
    if ($_GET !== []) throw new RuntimeException('Aquesta pàgina no admet dades a la URL', 422);
    require_once dirname(__DIR__, 2) . '/app/Uc076SubsanationConfig.php';
    $config = Uc076SubsanationConfig::load();
    Uc076SubsanationConfig::assertReady($config);
    foreach (['LegacyInvoiceReadContext', 'LegacyInvoiceReadAuthorization', 'LegacyInvoiceMutationAuthorization',
        'SifAuthenticatedActor', 'IntranetMutationCsrf', 'Uc076SubsanationAccess', 'Uc076InvoiceSelection'] as $class) {
        if (!is_file(dirname(__DIR__, 2) . '/app/' . $class . '.php')) throw new RuntimeException('Dependència UC-076 absent', 503);
        require_once dirname(__DIR__, 2) . '/app/' . $class . '.php';
    }
    foreach (['Uc076SubsanationWorkflow.php', 'Uc076SubsanationSessionTransport.php', 'SifInternalApiClient.php',
        'ajax/alumnes/uc076-registre-subsanacio.php', 'js/uc076-registre-subsanacio.js', 'css/uc076-registre-subsanacio.css'] as $file) {
        if (!is_file(dirname(__DIR__, 2) . '/' . (str_starts_with($file, 'js/') || str_starts_with($file, 'css/') || str_starts_with($file, 'ajax/') ? 'public/' . $file : 'app/' . $file))) throw new RuntimeException('Dependència de pantalla absent', 503);
    }
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/factura/');
    $actor = Uc076SubsanationAccess::resolve($user, $intranet, $config);
    $selection = null; $selectionId = '';
    if ($method === 'POST') {
        if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/x-www-form-urlencoded') {
            throw new RuntimeException('Format del traspàs no admès', 415);
        }
        if (array_diff(array_keys($_POST), ['selection_id', 'entry_csrf']) !== []
            || !is_string($_POST['entry_csrf'] ?? null)) throw new RuntimeException('Traspàs de factura invàlid', 422);
        IntranetMutationCsrf::assertValid('uc076_entry', ['REQUEST_METHOD' => 'POST', 'HTTP_X_CSRF_TOKEN' => $_POST['entry_csrf']]);
        $selection = Uc076InvoiceSelection::resolve($_SESSION, $actor, $_POST['selection_id'] ?? null);
        $selectionId = $_POST['selection_id'];
    }
    $csrf = IntranetMutationCsrf::token('uc076_subsanation');
    LegacyInvoiceReadContext::persist($user, $intranet);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 415, 422, 503], true) ? $code : 503);
    echo 'El circuit de subsanació fiscal no està disponible per a aquest accés.';
    return;
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Subsanar un registre fiscal</title><link rel="stylesheet" href="/css/uc076-registre-subsanacio.css"><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main id="uc076" data-csrf="<?= $escape($csrf) ?>" data-can-approve="<?= $actor['can_approve'] ? '1' : '0' ?>" data-can-execute="<?= $actor['can_execute'] ? '1' : '0' ?>" data-selection-id="<?= $escape($selectionId) ?>" data-selected-uuid="<?= $escape($selection['uuid_factura'] ?? '') ?>">
<h1>Subsanar un registre fiscal</h1>
<p>Aquest circuit corregeix el registre perquè reflecteixi la factura immutable. Si la factura mateixa és incorrecta, cal revisar-ne el tractament a UC-074.</p>
<p id="uc076-status" role="status" aria-live="polite">Consultant l’operació…</p>
<button id="uc076-status-reload" type="button">Recuperar l’estat de la sessió</button>
<form id="uc076-prepare" hidden>
<?php if ($selection !== null): ?><p>Factura seleccionada: <strong><?= $escape($selection['num_visible']) ?></strong>. Revisa la proposta del SIF abans de confirmar.</p><?php endif; ?>
<label>UUID de la factura consultada<input name="uuid_factura" required maxlength="36" autocomplete="off" value="<?= $escape($selection['uuid_factura'] ?? '') ?>"<?= $selection !== null ? ' readonly' : '' ?>></label>
<label>Motiu fiscal<select name="reason" required><option value="">Selecciona un motiu</option><?php foreach ($config['reason_codes'] as $reason): ?><option value="<?= $escape($reason) ?>"><?= $escape($reason) ?></option><?php endforeach; ?></select></label>
<label>Situació que SIF ha de verificar<select name="subsanation_kind" required>
<option value="SUBSANACION">Registre acceptat per l’AEAT</option><option value="SIN_REGISTRO_PREVIO">Rebuig confirmat sense registre admès a l’AEAT</option><option value="SUBSANACION_RECHAZADA">Subsanació rebutjada d’un registre existent a l’AEAT</option></select></label>
<p>SIF verifica les respostes de remissió conservades i reconstrueix els camps fiscals amb la factura immutable. La selecció d’una opció no substitueix aquesta comprovació.</p>
<p>Si l’alta encara no s’ha enviat o el resultat és incert, consulta l’estat de la remissió anterior abans de preparar una correcció.</p>
<label>Detall<textarea name="detail" maxlength="2000"></textarea></label>
<label>Base jurídica<textarea name="legal_basis" required minlength="12" maxlength="2000"></textarea></label>
<label>Fets que justifiquen la subsanació<textarea name="business_facts" required minlength="12" maxlength="4000"></textarea></label>
<button type="submit">Obtenir proposta per revisar</button></form>
<form id="uc076-recover"><h2>Recuperar una operació</h2>
<label>Paquet de continuació<textarea name="continuation" required maxlength="60000" spellcheck="false"></textarea></label>
<button type="submit">Consultar la mateixa operació</button></form>
<section id="uc076-review" hidden><h2>Revisió de l’operació</h2><dl id="uc076-summary"></dl>
<label>Paquet de continuació<textarea id="uc076-continuation" readonly spellcheck="false"></textarea></label>
<p>Conserva aquest paquet al canal intern autoritzat abans de confirmar. Permet recuperar la mateixa petició si es perd la sessió; una aprovació es pot traspassar a l’executor.</p>
<label id="uc076-confirm-label"><input id="uc076-confirmed" type="checkbox"> He revisat la factura, la proposta i la justificació d’aquesta acció.</label>
<div class="actions"><button id="uc076-approve" type="button" hidden>Confirmar l’aprovació</button><button id="uc076-execute" type="button" hidden>Confirmar el registre de subsanació</button><button id="uc076-refresh" type="button" hidden>Consultar resultat SIF</button><button id="uc076-reset" type="button" hidden>Preparar una altra operació</button></div></section>
<noscript>Cal JavaScript per revisar i confirmar aquesta operació.</noscript>
</main><script src="/js/uc076-registre-subsanacio.js" defer></script></body></html>
