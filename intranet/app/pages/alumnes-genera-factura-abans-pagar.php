<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInvoiceBeforePaymentAccess.php';
if (!SifInvoiceBeforePaymentAccess::devEnabled()) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'UC004_DEV_FLAG_OFF';
    return;
}
header('Cache-Control: private, no-store, max-age=0');
$stage = 'SESSION';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    if (!$configOk) {
        throw new RuntimeException('SESSION_UNAVAILABLE', (int)($intraSessionFailureStatus ?? 503));
    }
    $stage = 'READ';
    $user = SifInvoiceBeforePaymentAccess::devUser();
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || $logoutCsrf === '') {
        throw new RuntimeException('SESSION_INCOMPLETE', 401);
    }
    $_SESSION['dev_seen_at'] = time();
    $stage = 'SHELL';
    require_once dirname(__DIR__) . '/IntranetDevHome.php';
    require_once dirname(__DIR__) . '/IntranetDevAccess.php';
    require_once dirname(__DIR__) . '/Uc004InvoiceBeforePaymentPageView.php';
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render(
            $reader, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">',
            null, ['route'=>'/alumnes/genera-factura-abans-pagar/', 'content'=>Uc004InvoiceBeforePaymentPageView::renderWorkspace(SifInvoiceBeforePaymentAccess::devActor($user)['actor_id'] === 'meriem_developer')]
        );
    } finally {
        if (isset($reader->connexio) && $reader->connexio instanceof mysqli) {
            $reader->desconectarBD();
        }
    }
    IntranetDevAccess::renderUc004Portal($shell);
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    if (!in_array($status, [401,403,405], true)) $status = 503;
    $reference = bin2hex(random_bytes(8));
    error_log('INTRA_UC004_PAGE_FAIL ref=' . $reference . ' stage=' . $stage . ' http=' . $status);
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-UC004-Reference: ' . $reference);
    echo ($status === 401 ? 'Sessió no disponible. Torna a iniciar sessió.' : ($status === 403 ? 'Accés no autoritzat.' : 'No es pot carregar Generar factura abans de pagar.')) . ' Referència: ' . $reference;
}
