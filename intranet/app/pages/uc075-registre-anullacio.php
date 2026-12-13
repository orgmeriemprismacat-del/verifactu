<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    http_response_code(405);
    echo 'Mètode no permès';
    return;
}
require_once dirname(__DIR__, 2) . '/app/Uc075CancellationConfig.php';
$user = $intranet = null;
try {
    $config = Uc075CancellationConfig::load();
    Uc075CancellationConfig::assertReady($config); // OFF before session, HTML or CSRF.
    foreach (['LegacyInvoiceReadContext', 'LegacyInvoiceReadAuthorization',
        'LegacyInvoiceMutationAuthorization', 'SifAuthenticatedActor', 'IntranetMutationCsrf',
        'Uc075CancellationAccess'] as $class) {
        if (!is_file(dirname(__DIR__, 2) . '/app/' . $class . '.php')) {
            throw new RuntimeException('Dependència fiscal absent', 503);
        }
        require_once dirname(__DIR__, 2) . '/app/' . $class . '.php';
    }
    foreach (['js/uc075-registre-anullacio.js', 'css/uc075-registre-anullacio.css',
        'ajax/alumnes/uc075-registre-anullacio.php', 'Uc075CancellationWorkflow.php',
        'SifInternalApiClient.php'] as $file) {
        if (!is_file(dirname(__DIR__, 2) . '/' . (str_starts_with($file, 'js/') || str_starts_with($file, 'css/') || str_starts_with($file, 'ajax/') ? 'public/' . $file : 'app/' . $file))) {
            throw new RuntimeException('Dependència de la pantalla absent', 503);
        }
    }
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/factura/');
    $actor = Uc075CancellationAccess::resolve($user, $intranet, $config);
    $csrf = IntranetMutationCsrf::token('uc075_cancellation');
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 503], true) ? $code : 503);
    echo 'El circuit d’anul·lació fiscal no està disponible per a aquest accés.';
    return;
} finally {
    if (class_exists('LegacyInvoiceReadContext', false)) {
        LegacyInvoiceReadContext::persist($user, $intranet);
    }
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$selectedUuid = $_GET['uuid_factura'] ?? null;
if (!is_string($selectedUuid) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $selectedUuid) !== 1) {
    $selectedUuid = null;
}
?><!doctype html>
<html lang="ca">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Registre d’anul·lació fiscal</title><link rel="stylesheet" href="/css/uc075-registre-anullacio.css"><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main id="uc075" data-csrf="<?= $escape($csrf) ?>" data-can-approve="<?= $actor['can_approve'] ? '1' : '0' ?>" data-can-execute="<?= $actor['can_execute'] ? '1' : '0' ?>">
<h1>Registre d’anul·lació fiscal</h1>
<p>Revisa la causa fiscal abans d’aprovar. Aquesta operació no retorna diners ni cancel·la una matrícula. La confirmació posa el registre a la cua; l’acceptació de l’AEAT es consulta separadament.</p>
<p id="uc075-status" role="status" aria-live="polite">Consultant l’operació…</p>
<form id="uc075-prepare">
<?php if ($selectedUuid !== null): ?><input type="hidden" name="uuid_factura" value="<?= $escape(strtolower($selectedUuid)) ?>"><p>Factura seleccionada des de la consulta. En preparar es mostraran les dades SIF per revisar-les.</p><?php else: ?><label>Número de factura<input name="invoice_number" required maxlength="40" autocomplete="off" placeholder="Número exacte de la factura"></label><?php endif; ?>
<label>Motiu fiscal<select name="reason" required><option value="">Selecciona un motiu</option><?php foreach ($config['reason_codes'] as $reason): ?><option value="<?= $escape($reason) ?>"><?= $escape($reason) ?></option><?php endforeach; ?></select></label>
<label>Modalitat<select name="cancellation_mode" required><option value="NORMAL">Registre existent</option><option value="RECHAZO_PREVIO">Després d’un rebuig previ</option><option value="SIN_REGISTRO_PREVIO">Sense intent AEAT previ acreditat</option></select></label>
<label>Detall<textarea name="detail" maxlength="2000"></textarea></label>
<label>Base jurídica<textarea name="legal_basis" required minlength="12" maxlength="2000"></textarea></label>
<label>Fets que justifiquen l’anul·lació<textarea name="business_facts" required minlength="12" maxlength="4000"></textarea></label>
<button type="submit">Preparar per revisar</button></form>
<form id="uc075-import" hidden><h2>Recuperar una operació existent</h2>
<p>Enganxa el paquet de continuació conservat. L’aprovador pot recuperar la mateixa petició; l’executor consultarà a SIF els fets, la justificació i la persona que va aprovar-la abans de confirmar. Importar i consultar no creen cap registre ni reenvien res a l’AEAT.</p>
<label>Paquet de continuació<textarea name="handoff" required maxlength="8192" spellcheck="false"></textarea></label>
<button type="submit">Revisar per executar</button></form>
<section id="uc075-review" hidden><h2>Operació preparada</h2><dl id="uc075-summary"></dl>
<div id="uc075-handoff" hidden><label>Paquet de continuació<textarea id="uc075-handoff-value" readonly spellcheck="false"></textarea></label><p>Conserva’l abans de confirmar, en el canal intern autoritzat, per reprendre l’operació si es perd la sessió. Quan hi hagi aprovació es pot lliurar a l’executor. No acredita acceptació de l’AEAT.</p></div>
<label><input id="uc075-confirmed" type="checkbox"> He revisat la factura, el motiu, la modalitat i la justificació d’aquesta acció.</label>
<div class="actions"><button id="uc075-approve" type="button" hidden>Aprovar la classificació</button><button id="uc075-execute" type="button" hidden>Confirmar el registre d’anul·lació</button><button id="uc075-refresh" type="button">Consultar l’operació</button><button id="uc075-reset" type="button">Preparar una altra operació</button></div></section>
<noscript>Cal JavaScript per revisar i confirmar aquesta operació.</noscript>
</main><script src="/js/uc075-registre-anullacio.js" defer></script></body></html>
