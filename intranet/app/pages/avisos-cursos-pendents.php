<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
$root = dirname(__DIR__, 2);
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('NOTICE_PAGE_GET_REQUIRED', 405);
    }
    require_once $root . '/app/IntranetPendingNoticeAccess.php';
    $user = IntranetPendingNoticeAccess::open();
    $csrf = IntranetPendingNoticeAccess::token();
    $canEditObservations = false;
    try {
        IntranetPendingNoticeAccess::assertMayEditObservations($user);
        $canEditObservations = true;
    } catch (Throwable) {
        // Missing permission or disabled writer: show the existing read-only column.
    }
    $canPrepare = false;
    if (getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') === '1') {
        try {
            IntranetPendingNoticeAccess::assertMayPrepareSend($user);
            $canPrepare = true;
        } catch (Throwable) {
            // A viewing role does not acquire send privileges from the UI.
        }
    }
    require_once $root . '/app/IntranetDevHome.php';
    require_once $root . '/app/IntranetDevAccess.php';
    $safeCsrf = htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    // Rendering never mutates data. Observation edits use a separate guarded POST.
    $content = <<<'HTML'
<section class="card card-blau mt-4" id="intra-pending-notice" data-csrf="__CSRF__" data-can-prepare="__CAN_PREPARE__" data-can-edit-observations="__CAN_EDIT_OBSERVATIONS__">
  <div class="card-header text-center">
    <h2 class="h5 mb-0">AVÍS DE CURSOS PENDENTS · ESTAT DE PAGAMENT</h2>
  </div>
  <div class="card-body px-3 px-md-4">
    <p>Consulta <code>A_PAGAR</code> i <code>PAGAMENT</code> del WEB per decidir si un avís habitual ha d'incloure instruccions de pagament. Aquesta pantalla <strong>no envia correus</strong>.</p>
    <section aria-labelledby="notice-course-list-title">
      <h3 id="notice-course-list-title" class="h6 mb-3">Cursos pendents de confirmar</h3>
      <div class="intra-notice-editions mb-3">
        <label for="pending-notice-edition">Edicions pendents segons el WEB
          <select id="pending-notice-edition" class="form-control"><option value="">Carregant cursos pendents…</option></select>
        </label>
        <button type="button" id="pending-notice-edition-refresh" class="btn btn-outline-secondary">Actualitzar cursos pendents</button>
        <button type="button" id="pending-notice-edition-next" class="btn btn-outline-secondary" hidden>Carregar més edicions</button>
        <output id="pending-notice-edition-status" class="d-block" aria-live="polite" role="status"></output>
      </div>
      <form id="intra-pending-notice-list-form" autocomplete="off">
        <div class="intra-notice-filters">
          <label for="pending-notice-course">Codi del curs
            <input class="form-control" id="pending-notice-course" name="curs" type="text" minlength="1" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" required>
          </label>
          <label for="pending-notice-year">Any
            <input class="form-control" id="pending-notice-year" name="any" type="number" min="2000" max="2099" step="1" value="__YEAR__" required>
          </label>
          <label for="pending-notice-month">Mes (opcional)
            <input class="form-control" id="pending-notice-month" name="mes" type="text" maxlength="24" pattern="[A-Za-z0-9._-]*" placeholder="Ex. 11">
          </label>
          <button type="submit" class="btn btn-primary">Consultar matrícules</button>
        </div>
      </form>
      <output id="intra-pending-notice-list-status" class="d-block mt-3" aria-live="polite" role="status"></output>
      <div class="table-responsive mt-3" id="intra-pending-notice-table-wrap" hidden>
        <table class="table table-striped table-hover align-middle">
          <caption>Estat comercial de les matrícules del curs seleccionat. No acredita un deute fiscal.</caption>
          <thead><tr><th scope="col">Avisar</th><th scope="col">Matrícula</th><th scope="col">Alumne</th><th scope="col">Correu</th><th scope="col">Edició</th><th scope="col">Inscripció</th><th scope="col">Observacions</th><th scope="col">Avís anterior</th><th scope="col">Estat WEB</th><th scope="col">Pendent</th><th scope="col">Acció</th></tr></thead>
          <tbody id="intra-pending-notice-tbody"></tbody>
        </table>
      </div>
      <div class="intra-notice-actions mt-3">
        <button type="button" id="intra-pending-notice-next" class="btn btn-outline-secondary" hidden>Carregar més matrícules</button>
        <button type="button" id="intra-pending-notice-drafts" class="btn btn-outline-primary" disabled>Previsualitzar avisos seleccionats</button>
        <button type="button" id="intra-pending-notice-prepare" class="btn btn-outline-secondary" disabled hidden>Registrar a la cua (sense enviar correus)</button>
      </div>
      <output id="intra-pending-notice-queue-status" class="d-block mt-3" role="status" aria-live="polite"></output>
      <div id="intra-pending-notice-drafts-output" class="intra-notice-drafts mt-3" aria-live="polite" hidden></div>
    </section>
    <hr class="my-4">
    <section aria-labelledby="notice-single-title">
      <h3 id="notice-single-title" class="h6">Consulta d'una matrícula concreta</h3>
      <form id="intra-pending-notice-form" autocomplete="off">
        <label for="pending-notice-id" class="form-label">ID de la matrícula WEB</label>
        <div class="intra-notice-single-fields">
          <input class="form-control" type="number" min="1" max="2147483647" step="1" required inputmode="numeric" id="pending-notice-id" name="id_insc">
          <button type="submit" class="btn btn-primary">Consultar el pagament al WEB</button>
        </div>
      </form>
      <output id="intra-pending-notice-result" class="d-block mt-3" aria-live="polite" role="status"></output>
      <div id="intra-pending-notice-link" class="mt-3" hidden></div>
    </section>
    <p class="small text-muted mt-4">Els imports del WEB serveixen per preparar comunicacions habituals i poden estar pendents de sincronització amb el SIF. Les reclamacions formals i els casos especials es revisen per separat. L'enviament real, els destinataris i les plantilles s'han de validar abans d'activar-los.</p>
  </div>
</section>
HTML;
    $content = str_replace(
        ['__CSRF__', '__YEAR__', '__CAN_PREPARE__', '__CAN_EDIT_OBSERVATIONS__'],
        [$safeCsrf, htmlspecialchars(date('Y'), ENT_QUOTES, 'UTF-8'), $canPrepare ? '1' : '0', $canEditObservations ? '1' : '0'],
        $content
    );
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('NOTICE_PAGE_SESSION_INVALID', 401);
    }
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render($reader, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">',
            null, ['route'=>IntranetPendingNoticeAccess::ROUTE, 'content'=>$content]);
    } finally {
        try { $reader->desconectarBD(); } catch (Throwable) {}
    }
    IntranetDevAccess::renderNoticePortal($shell);
} catch (Throwable $error) {
    $status = in_array((int) $error->getCode(), [401,403,404,405], true)
        ? (int) $error->getCode() : 503;
    error_log('INTRA_PENDING_NOTICE_PAGE_FAILED ' . get_class($error) . ' status=' . $status);
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot obrir la revisió dels avisos. Comprova els permisos i la configuració.';
}
