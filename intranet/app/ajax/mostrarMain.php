<?php

declare(strict_types=1);

// Explicitly allowlisted initial views only. Never invoke the general legacy dispatcher for arbitrary routes.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 2);
require_once $root . '/app/Uc001ReadChannelGate.php';
require_once $root . '/app/Uc001InvoicePageView.php';
require_once $root . '/app/SifInvoiceReadContext.php';
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/inc/missatgesError.php';

try {
    if (($_GET['url'] ?? null) === '/alumnes/genera-factura-abans-pagar/') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
        if (array_keys($_GET) !== ['url']) throw new RuntimeException('INVALID_ROUTE', 422);
        require_once $root . '/app/SifInvoiceBeforePaymentAccess.php';
        if (!SifInvoiceBeforePaymentAccess::devEnabled()) throw new RuntimeException('UC004_DEV_FLAG_OFF', 503);
        LegacyInvoiceMutationAuthorization::assertSameOrigin();
        require $root . '/app/inc/comprovarSessio.php';
        if (!($configOk ?? false)) throw new RuntimeException('SESSION_REQUIRED', 401);
        $user = SifInvoiceBeforePaymentAccess::devUser();
        require_once $root . '/app/Intranet.php';
        $intranet = new Intranet(serialize($user));
        session_write_close();
        header('Content-Type: text/html; charset=utf-8');
        echo $intranet->mostrarFacturaAbansPagarDev();
        exit;
    }
    // CUR-002: independent READ ACL, no generic legacy dispatch.
    if (($_GET['url']??null)==='/curs/mostrar-curs/') {
        if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
            header('Allow: GET');
            throw new RuntimeException('METHOD_NOT_ALLOWED',405);
        }
        if (array_keys($_GET)!==['url']) throw new RuntimeException('INVALID_ROUTE',422);
        if (in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'',['cross-site','same-site'],true))
            throw new RuntimeException('ORIGIN_NOT_ALLOWED',403);
        $app=dirname(__DIR__);
        require_once $app.'/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_REQUIRED',503);
        require $app.'/inc/comprovarSessio.php';
        if (!($configOk??false)||session_status()!==PHP_SESSION_ACTIVE) throw new RuntimeException('SESSION_REQUIRED',401);
        require_once $app.'/SifAuthenticatedActor.php';
        require_once $app.'/LegacyInvoiceReadAuthorization.php';
        $user=SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']??null);
        LegacyInvoiceReadAuthorization::assertCanView($user,'/curs/mostrar-curs/');
        session_write_close();
        require_once $app.'/Intranet.php';
        header('Content-Type: text/html; charset=utf-8');
        echo Intranet::mostrarCursDev();
        exit;
    }
    // CUR-010: separate academic read gate. Preserve every UC-001 check below.
    if (($_GET['url'] ?? null) === '/cursos/previ-inici-cursos/estat-cursos/') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            throw new RuntimeException('Metode no permes', 405);
        }
        if (array_diff(array_keys($_GET), ['url']) !== []) {
            throw new RuntimeException('Ruta de consulta no admesa', 422);
        }
        if (in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site','same-site'], true)) {
            throw new RuntimeException('Origen no permes', 403);
        }
        $app = dirname(__DIR__);
        require_once $app . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development') throw new RuntimeException('DEV_REQUIRED', 503);
        require $app . '/inc/comprovarSessio.php';
        if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('SESSION_REQUIRED', 401);
        }
        require_once $app . '/SifAuthenticatedActor.php';
        require_once $app . '/LegacyInvoiceReadAuthorization.php';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        LegacyInvoiceReadAuthorization::assertCanView($user, '/cursos/previ-inici-cursos/estat-cursos/');
        require_once $app . '/CourseStatusPreviewBridge.php';
        require_once $app . '/CourseStatusExecutionBridge.php';
        $confirmationAuthorized = CourseStatusExecutionBridge::canRender($user);
        $previewCsrf = null;
        if (CourseStatusPreviewBridge::available()) {
            require_once $app . '/IntranetMutationCsrf.php';
            $previewCsrf = IntranetMutationCsrf::token('course_state');
        }
        session_write_close();
        // #2191 supplies the one canonical reader. Do not silently restore legacy SQL.
        if (!is_file($app . '/CourseStatusReader.php') || !is_file($app . '/ajax/cursos/buscarCursos.php')) {
            throw new RuntimeException('COURSE_STATUS_DEPENDENCY_REQUIRED', 503);
        }
        require_once $app . '/Intranet.php';
        header('Content-Type: text/html; charset=utf-8');
        echo Intranet::mostrarEstatCursosDev($previewCsrf, $confirmationAuthorized);
        exit;
    }
    Uc001ReadChannelGate::assertReady('SIF_UC001_INVOICE_PAGE_ENABLED');
    if (getenv('SIF_UC007_QUERY_ENABLED') !== '1') {
        throw new RuntimeException('Consulta no preparada', 503);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Metode no permes', 405);
    }
    $route = $_GET['url'] ?? null;
    if (!is_string($route) || $route !== Uc001InvoicePageView::ROUTE) {
        throw new RuntimeException('Ruta de consulta no admesa', 422);
    }
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    SifInvoiceReadContext::authenticate($route);

    header('Content-Type: text/html; charset=utf-8');
    echo Uc001InvoicePageView::render();
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 405, 422, 503], true) ? $code : 503;
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    missatgeError($status);
}
