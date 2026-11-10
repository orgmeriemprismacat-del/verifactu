<?php
declare(strict_types=1);

/**
 * Real Intranet DEV page. Permissions are read on each request from
 * intra_dev.apartats by the same authority used by the sidebar.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');

$root = dirname(__DIR__, 2);
$renderBufferLevel = ob_get_level();
try {
    require_once $root . '/app/IntranetPaymentLinkAuthorization.php';
    require_once $root . '/app/IntranetDevHome.php';
    require_once $root . '/app/IntranetDevAccess.php';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Mètode no permès', 405);
    }
    if (!in_array($_SERVER['HTTP_HOST'] ?? '', [
        'intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'
    ], true)) {
        throw new RuntimeException('Ruta exclusiva d’INTRA DEV', 404);
    }
    $user = IntranetPaymentLinkAuthorization::open();
    $_SESSION['dev_seen_at'] = time();
    if (!isset($_SESSION['csrf_sif_link_admin'])
        || !is_string($_SESSION['csrf_sif_link_admin'])
        || preg_match('/^[a-f0-9]{64}$/D', $_SESSION['csrf_sif_link_admin']) !== 1) {
        $_SESSION['csrf_sif_link_admin'] = bin2hex(random_bytes(32));
    }
    $csrf = htmlspecialchars($_SESSION['csrf_sif_link_admin'], ENT_QUOTES, 'UTF-8');
    $id = filter_input(INPUT_GET, 'id_insc', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $idpag = filter_input(INPUT_GET, 'idpag', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $logoutCsrf = htmlspecialchars((string) ($_SESSION['dev_csrf'] ?? ''), ENT_QUOTES, 'UTF-8');
    if ($logoutCsrf === '') {
        throw new RuntimeException('Sessió DEV incompleta', 401);
    }

    ob_start();
    ?>
<section class="payment-link-card" id="payment-link-admin"
  data-api="/ajax/facturacio/sifBloquejarEnllacPagament.php"
  data-csrf="<?= $csrf ?>"
  data-link-enabled="<?= getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') === '1' ? '1' : '0' ?>">
<h2>Anul·lar un enllaç de pagament</h2>
<p class="payment-link-intro">Només anul·la l'autorització de pagament de la inscripció original. No elimina deutes, factures ni cobraments confirmats.</p>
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
<button id="preview-link" type="button">Verificar inscripció i IDPAG</button>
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
</section>
    <?php
    $content = (string) ob_get_clean();
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render(
            $reader, $user, '',
            '<input type="hidden" name="csrf" value="' . $logoutCsrf . '">',
            null,
            ['route' => IntranetPaymentLinkAuthorization::ROUTE, 'content' => $content]
        );
    } finally {
        try { $reader->closeStmt(); } catch (Throwable) {}
        $reader->desconectarBD();
    }
    IntranetDevAccess::renderPaymentLinkAdminPortal($shell);
} catch (Throwable $error) {
    // Never discard unrelated output buffers opened by the runtime.
    while (ob_get_level() > $renderBufferLevel) { ob_end_clean(); }
    $status = (int) $error->getCode();
    http_response_code(in_array($status, [401, 403, 404, 405], true) ? $status : 503);
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    header('Content-Type: text/plain; charset=utf-8');
    exit(in_array($status, [401, 403], true)
        ? 'No tens permís per anul·lar enllaços de pagament.'
        : 'Gestió d’enllaços de pagament no disponible.');
}
