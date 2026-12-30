<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
$root = dirname(__DIR__, 2);
$phase = 'ACCESS';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('NOTICE_PAGE_GET_REQUIRED', 405);
    }
    require_once $root . '/app/IntranetPendingNoticeAccess.php';
    $user = IntranetPendingNoticeAccess::openList();
    $phase = 'NOTICE_CHANNEL';
    $preview = getenv('INTRA_PENDING_NOTICE_PREVIEW_ENABLED') === '1';
    require_once $root . '/app/PendingNoticeQa.php';
    $qaStatus = $preview ? PendingNoticeQa::availability($user) : '';
    require_once $root . '/app/PendingCourseNoticeHistory.php';
    $canResponse = $preview && $qaStatus === '' && PendingCourseNoticeHistory::storageAvailable();
    $csrf = IntranetPendingNoticeAccess::token();
    $canEditObservations = false;
    try {
        if ($preview) {
            IntranetPendingNoticeAccess::assertMayEditObservations($user);
            $canEditObservations = true;
        }
    } catch (Throwable) {
        // Missing permission or disabled writer: show the existing read-only column.
    }
    $canPrepare = false;
    if ($preview && getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') === '1') {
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
<section class="card card-blau mt-4" id="intra-pending-notice" data-qa="__QA__" data-preview="__PREVIEW__" data-csrf="__CSRF__" data-can-prepare="__CAN_PREPARE__" data-can-edit-observations="__CAN_EDIT_OBSERVATIONS__" data-can-response="__CAN_RESPONSE__">
  <div class="card-body px-3 px-md-4">
    <section aria-labelledby="notice-course-list-title">
      <h3 id="notice-course-list-title" class="h6 mb-3">Cursos pendents de confirmar</h3>
      <p class="notice-read">Pots consultar les matrícules i els avisos anteriors. La previsualització i l’enviament de proves estan desactivats.</p>
      <p class="notice-preview">Selecciona fins a 30 alumnes de la mateixa edició per revisar els avisos. Els enviaments de prova només arriben a la bústia de DEV.</p>
      <p class="notice-preview" data-qa-reason>__QA_REASON__</p>
      <dialog id="cur012-confirm" aria-labelledby="cur012-title">
        <h3 id="cur012-title" class="h5">Enviar a la bústia de proves?</h3>
        <p></p><output role="status"></output>
        <form method="dialog" class="intra-notice-actions mt-3">
          <button value="close" class="btn btn-outline-secondary" autofocus>Tanca</button>
          <button type="button" class="btn btn-primary" data-confirm>Confirma i envia a proves</button>
        </form>
      </dialog>
      <dialog id="cur012-response" aria-labelledby="cur012-response-title">
        <h3 id="cur012-response-title" class="h5">Enregistrar resposta de l’alumne</h3>
        <p data-recipient></p>
        <label for="cur012-response-text">Resposta d’interès pel curs</label>
        <textarea id="cur012-response-text" class="form-control" rows="4" maxlength="16384" required></textarea>
        <div data-response-preview hidden>
          <p>Assumpte: <strong data-subject></strong></p>
          <pre class="intra-notice-mail-text" data-body></pre>
          <p>Es desarà la resposta i s’enviaran el correu de confirmació i el resguard només a la bústia de proves.</p>
        </div>
        <output role="status" aria-live="polite"></output>
        <form method="dialog" class="intra-notice-actions mt-3">
          <button value="close" class="btn btn-outline-secondary">Tanca</button>
          <button type="button" class="btn btn-outline-primary" data-preview-response>Previsualitzar correu</button>
          <button type="button" class="btn btn-primary" data-save-response hidden>Desar i enviar a proves</button>
        </form>
      </dialog>
      <div class="intra-notice-editions mb-3">
        <label for="pending-notice-edition">Edició
          <select id="pending-notice-edition" class="form-control"><option value="">Carregant cursos pendents…</option></select>
        </label>
        <button type="button" id="pending-notice-edition-refresh" class="btn btn-outline-secondary">Actualitzar</button>
        <button type="button" id="pending-notice-edition-next" class="btn btn-outline-secondary" hidden>Carregar més edicions</button>
        <output id="pending-notice-edition-status" class="d-block" aria-live="polite" role="status"></output>
      </div>
      <details><summary>Cerca manual per codi i edició</summary>
      <form id="intra-pending-notice-list-form" autocomplete="off">
        <div class="intra-notice-filters">
          <label for="pending-notice-course">Codi del curs
            <input class="form-control" id="pending-notice-course" name="curs" type="text" minlength="1" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*" required>
          </label>
          <label for="pending-notice-year">Any
            <input class="form-control" id="pending-notice-year" name="any" type="number" min="2000" max="2099" step="1" value="__YEAR__" required>
          </label>
          <label for="pending-notice-month">Mes
            <input class="form-control" id="pending-notice-month" name="mes" type="text" maxlength="24" pattern="[A-Za-z0-9._\-]*" placeholder="Ex. 11" required>
          </label>
          <button type="submit" class="btn btn-primary">Consultar matrícules</button>
        </div>
      </form></details>
      <output id="intra-pending-notice-list-status" class="d-block mt-3" aria-live="polite" role="status"></output>
      <div class="intra-notice-actions mt-3" data-selection hidden>
        <output role="status"></output>
        <button type="button" class="btn btn-sm btn-outline-primary" data-select>Selecciona fins a 30 alumnes</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-clear>Desmarca tothom</button>
      </div>
      <div class="table-responsive mt-3" id="intra-pending-notice-table-wrap" hidden>
        <table class="table table-striped table-hover align-middle">
          <caption>Imports segons les inscripcions del WEB. Els casos especials requereixen revisió.</caption>
          <thead><tr><th scope="col">Avisar</th><th scope="col">Matrícula</th><th scope="col">Alumne</th><th scope="col">Correu</th><th scope="col">Edició</th><th scope="col">Inscripció</th><th scope="col">Observacions</th><th scope="col">Resposta de l’alumne</th><th scope="col">Avís anterior</th><th scope="col">Pagament</th><th scope="col">Pendent</th><th scope="col">Acció</th></tr></thead>
          <tbody id="intra-pending-notice-tbody"></tbody>
        </table>
      </div>
      <div class="intra-notice-actions mt-3">
        <button type="button" id="intra-pending-notice-next" class="btn btn-outline-secondary" hidden>Carregar més matrícules</button>
        <button type="button" id="intra-pending-notice-drafts" class="btn btn-outline-primary" disabled>Previsualitzar avisos seleccionats</button>
        <button type="button" id="intra-pending-notice-prepare" class="btn btn-outline-secondary" disabled hidden>Registrar a la cua (sense enviar correus)</button>
      </div>
      <dialog id="notice-confirm" aria-labelledby="notice-confirm-title">
        <h3 id="notice-confirm-title" class="h5">Registrar els avisos a la cua?</h3>
        <p>Els avisos que necessitin un enllaç de pagament quedaran retinguts. No s’enviarà cap correu.</p>
        <form method="dialog" class="intra-notice-actions">
          <button value="cancel" class="btn btn-outline-secondary" autofocus>Cancel·lar</button>
          <button value="prepare" class="btn btn-primary">Registrar a la cua</button>
        </form>
      </dialog>
      <output id="intra-pending-notice-queue-status" class="d-block mt-3" role="status" aria-live="polite"></output>
      <div id="intra-pending-notice-drafts-output" class="intra-notice-drafts mt-3" aria-live="polite" hidden></div>
    </section>
    <div class="notice-preview"><hr class="my-4">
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
    </div>
  </div>
</section>
HTML;
    $content = str_replace(
        ['__QA__','__QA_REASON__','__PREVIEW__', '__CSRF__', '__YEAR__', '__CAN_PREPARE__', '__CAN_EDIT_OBSERVATIONS__', '__CAN_RESPONSE__'],
        [$preview && $qaStatus === '' ? '1' : '0', htmlspecialchars($qaStatus, ENT_QUOTES, 'UTF-8'), $preview ? '1' : '0', $safeCsrf, htmlspecialchars(date('Y'), ENT_QUOTES, 'UTF-8'), $canPrepare ? '1' : '0', $canEditObservations ? '1' : '0', $canResponse ? '1' : '0'],
        $content
    );
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('NOTICE_PAGE_SESSION_INVALID', 401);
    }
    $phase = 'NOTICE_PORTAL';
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
    $reference = bin2hex(random_bytes(8));
    error_log('INTRA_PENDING_NOTICE_PAGE_FAILED ref=' . $reference . ' stage=' . $phase
        . ' class=' . get_class($error) . ' status=' . $status
        . ' source=' . basename($error->getFile()) . ':' . $error->getLine());
    require_once $root . '/app/IntranetErrorPage.php';
    IntranetErrorPage::render($status, 'pending-notice', $reference);
}
