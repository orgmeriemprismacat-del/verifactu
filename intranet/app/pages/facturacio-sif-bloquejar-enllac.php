<?php

declare(strict_types=1);

/** Manual backoffice entry, not a public PAY checkout and not a debt writer. */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
    || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)
) {
    http_response_code(503);
    exit('Gestió d’enllaços no activada en aquest entorn.');
}

$root = dirname(__DIR__, 2);
$authorized = false;
$user = null;
$intranet = null;
try {
    ob_start();
    try {
        require_once $root . '/app/inc/comprovarSessio.php';
    } finally {
        ob_end_clean();
    }
    if (!isset($configOk) || !$configOk
        || !isset($_SESSION['usuari'], $_SESSION['intranet'])
    ) {
        throw new RuntimeException('Sessió no autoritzada', 401);
    }
    require_once $root . '/app/Usuari.php';
    require_once $root . '/app/Intranet.php';
    require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
    require_once $root . '/app/SifAuthenticatedActor.php';

    $user = is_object($_SESSION['usuari'])
        ? $_SESSION['usuari'] : unserialize((string) $_SESSION['usuari']);
    $intranet = is_object($_SESSION['intranet'])
        ? $_SESSION['intranet'] : unserialize((string) $_SESSION['intranet']);
    if (!is_object($user) || !is_object($intranet)) {
        throw new RuntimeException('Sessió no autoritzada', 401);
    }

    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $user, $intranet, '/alumnes/factura/'
    );
    [, $roles] = SifAuthenticatedActor::fromUser($user);
    $allowedRoles = array_values(array_filter(array_map('trim', explode(',',
        strtoupper((string) (getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: ''))
    ))));
    $actualRoles = array_map(static fn ($role): string => strtoupper(trim((string) $role)), $roles);
    if ($allowedRoles === [] || array_intersect($allowedRoles, $actualRoles) === []) {
        throw new RuntimeException('Accés restringit a gestió de facturació', 403);
    }

    if (empty($_SESSION['csrf_sif_link_admin'])) {
        $_SESSION['csrf_sif_link_admin'] = bin2hex(random_bytes(32));
    }
    $csrf = htmlspecialchars((string) $_SESSION['csrf_sif_link_admin'], ENT_QUOTES, 'UTF-8');
    $id = filter_input(INPUT_GET, 'id_insc', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $idpag = filter_input(INPUT_GET, 'idpag', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $authorized = true;
} catch (Throwable $error) {
    $status = in_array((int) $error->getCode(), [401, 403], true) ? (int) $error->getCode() : 503;
    http_response_code($status);
    exit($status === 503 ? 'Gestió d’enllaços no disponible.' : 'No tens accés a aquesta gestió.');
} finally {
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
    if (is_object($intranet)) {
        $_SESSION['intranet'] = serialize($intranet);
    }
}

if (!$authorized) {
    http_response_code(403);
    exit;
}
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bloquejar enllaç de pagament · Intranet PrisMa</title>
<link rel="stylesheet" href="/intranet-dev/css/sif-payment-link-admin.css">
<script defer src="/intranet-dev/js/sif-payment-link-admin.js"></script>
</head>
<body>
<main id="payment-link-admin"
  data-api="/ajax/facturacio/sifBloquejarEnllacPagament.php"
  data-csrf="<?= $csrf ?>"
  data-link-enabled="<?= getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') === '1' ? '1' : '0' ?>">
<h1>Bloquejar un enllaç antic de pagament</h1>
<p>Només anul·la l'autorització de pagament de la inscripció original. No elimina deutes, factures ni cobraments confirmats.</p>
<form id="payment-link-admin-form" autocomplete="off">
<label>ID de la inscripció del curs original
<input name="id_insc" id="id_insc" type="number" min="1" step="1" required value="<?= $id ?: '' ?>">
</label>
<label>IDPAG de l'enllaç antic
<input name="idpag" id="idpag" type="number" min="1" step="1" required value="<?= $idpag ?: '' ?>">
</label>
<label>Motiu
<select name="reason_code" id="reason_code" required>
<option value="">Selecciona un motiu</option>
<option value="WITHDRAWAL">Baixa del curs original (requereix DATA_BAIXA registrada)</option>
<option value="COURSE_CHANGE">Canvi de curs</option>
<option value="ADMIN_INVALIDATION">Anul·lació administrativa</option>
</select>
</label>
<button id="preview-link" type="button">Verificar la inscripció original</button>
<p id="preview-result" role="status" aria-live="polite"></p>
<label class="confirm">
<input id="confirm-link" type="checkbox" required disabled>
Confirmo que vull invalidar aquest enllaç antic. Sé que no s’anul·la el deute ni una factura ja emesa.
</label>
<button id="block-link" type="submit" disabled>Confirmar l'anul·lació de l'enllaç</button>
<p id="block-result" role="status" aria-live="polite"></p>
</form>
<section aria-labelledby="debt-original-title">
<h2 id="debt-original-title">Deute del curs original després d'una baixa</h2>
<p>Aquesta consulta revisa una única factura original vigent i els seus cobraments.
Si hi ha rectificacions, devolucions, crèdits, cobraments compartits o dades
incompletes, es bloqueja i requereix conciliació. No es pot cobrar des d'aquesta pantalla.</p>
<button id="preview-debt" type="button">Previsualitzar el deute del curs original</button>
<p id="debt-preview-result" role="status" aria-live="polite"></p>
<label class="confirm">
<input id="confirm-debt" type="checkbox" disabled>
Entenc que només es prepara un expedient intern: encara no genera cap enllaç cobrable,
ordre Redsys, factura o càrrec.
</label>
<button id="prepare-debt" type="button" disabled>Preparar expedient (no cobrable)</button>
<p id="debt-prepare-result" role="status" aria-live="polite"></p>
<div id="withdrawn-link-publish-area" hidden>
<label class="confirm">
<input id="confirm-publication" type="checkbox">
Confirmo que aquest pendent correspon a la factura original indicada,
que la secretaria ha autoritzat enviar un nou enllaç al pagador
i que l'enllaç caducarà sense reactivar-ne l'antic.
</label>
<button id="publish-debt-link" type="button" disabled>Publicar nou enllaç de pagament</button>
<p id="published-debt-url" role="status" aria-live="polite"></p>
</div>
<section aria-labelledby="cancel-new-link-title">
<h3 id="cancel-new-link-title">Anul·lar un enllaç nou de baixa</h3>
<p>Indica l'identificador de l'expedient original. No s'anul·la cap deute,
factura o cobrament bancari existent.</p>
<label>UUID de l'expedient de deute
<input type="text" id="cancel-new-link-uuid" maxlength="36" autocomplete="off">
</label>
<label class="confirm">
<input type="checkbox" id="confirm-cancel-new-link">
Confirmo l'anul·lació d'aquesta autorització de cobrament.
</label>
<button type="button" id="cancel-new-link" disabled>Anul·lar nou enllaç</button>
<p id="cancel-new-link-result" role="status" aria-live="polite"></p>
</section>
</section>
<p>No utilitzis aquesta pantalla per traspassar un grup a una escola: aquesta operació ha de ser atòmica i està pendent.</p>
</main>
</body>
</html>
