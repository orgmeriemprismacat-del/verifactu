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
    require_once $root . '/app/IntranetDevHome.php';
    require_once $root . '/app/IntranetDevAccess.php';
    $safeCsrf = htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $content = '<section class="card card-blau mt-4" id="intra-pending-notice" data-csrf="'
        . $safeCsrf . '">'
        . '<div class="card-header text-center"><h2 class="h5 mb-0">AVÍS DE CURSOS PENDENTS · REVISIÓ ECONÒMICA</h2></div>'
        . '<div class="card-body px-3 px-md-4">'
        . '<p>Aquesta primera pantalla recupera la comprovació econòmica per matrícula abans de preparar els avisos.'
        . ' No envia correus, no modifica pagaments ni crea enllaços.</p>'
        . '<form id="intra-pending-notice-form" autocomplete="off">'
        . '<label for="pending-notice-id" class="form-label">ID de la matrícula WEB</label>'
        . '<div class="d-flex flex-wrap gap-2"><input class="form-control" style="max-width:18rem"'
        . ' type="number" min="1" max="2147483647" step="1" required inputmode="numeric" id="pending-notice-id" name="id_insc">'
        . '<button type="submit" class="btn btn-primary">Consultar el pendent al SIF</button></div></form>'
        . '<output id="intra-pending-notice-result" class="d-block mt-3" aria-live="polite" role="status"></output>'
        . '<div id="intra-pending-notice-link" class="mt-3" hidden></div>'
        . '<p class="small text-muted mt-4">Una factura compartida, una rectificativa, una devolució,'
        . ' una conciliació pendent o una matrícula sense factura confirmada exigeixen revisió.'
        . ' Els camps llegats A_PAGAR i PAGAMENT no determinen el resultat.</p>'
        . '</div></section>';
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
