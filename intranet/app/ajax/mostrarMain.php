<?php

declare(strict_types=1);

// Explicitly allowlisted initial views only. Never invoke the general legacy dispatcher for arbitrary routes.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 2);
// UC004 has its own read-only view. Do not load UC001 or the legacy monolith
// for this route, even when the response is an error.
if (($_GET['url'] ?? null) === '/alumnes/genera-factura-abans-pagar/') {
    $stage = 'METHOD';
    $level = ob_get_level();
    ob_start();
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
        }
        $stage = 'ROUTE';
        if (array_keys($_GET) !== ['url']) throw new RuntimeException('INVALID_ROUTE', 422);
        $stage = 'DEV_GATE';
        require_once dirname(__DIR__) . '/SifInvoiceBeforePaymentAccess.php';
        if (!SifInvoiceBeforePaymentAccess::devEnabled()) throw new RuntimeException('UC004_DEV_FLAG_OFF', 503);
        $stage = 'ORIGIN';
        require_once dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';
        LegacyInvoiceMutationAuthorization::assertSameOrigin();
        $stage = 'SESSION';
        require dirname(__DIR__) . '/inc/comprovarSessio.php';
        if (!($configOk ?? false) || session_status() !== PHP_SESSION_ACTIVE) {
            // The session bootstrap records a controlled stage and distinguishes
            // an unavailable backend from a genuinely absent/invalid session.
            if (isset($intraSessionStage) && is_string($intraSessionStage)
                && preg_match('/^SESSION_[A-Z_]{1,48}$/D', $intraSessionStage) === 1) {
                $stage = $intraSessionStage;
            }
            $sessionStatus = ($intraSessionFailureStatus ?? 401) === 503 ? 503 : 401;
            throw new RuntimeException('SESSION_REQUIRED', $sessionStatus,
                ($intraSessionError ?? null) instanceof Throwable ? $intraSessionError : null);
        }
        $stage = 'ACL_READ';
        SifInvoiceBeforePaymentAccess::devUser();
        session_write_close();
        // comprovarSessio.php executes in this scope and assigns $root to app/.
        // Resolve paths against this file, never against a mutable include variable.
        $stage = 'RENDER_INCLUDE';
        $viewFile = dirname(__DIR__) . '/Uc004InvoiceBeforePaymentPageView.php';
        if (!is_file($viewFile) || !is_readable($viewFile)) {
            throw new RuntimeException('UC004_VIEW_FILE_UNAVAILABLE', 503);
        }
        require_once $viewFile;
        $stage = 'RENDER_CLASS';
        if (!class_exists(Uc004InvoiceBeforePaymentPageView::class, false)) {
            throw new RuntimeException('UC004_VIEW_CLASS_UNAVAILABLE', 503);
        }
        $stage = 'RENDER';
        $html = Uc004InvoiceBeforePaymentPageView::render();
        while (ob_get_level() > $level) ob_end_clean();
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
    } catch (Throwable $error) {
        while (ob_get_level() > $level) ob_end_clean();
        $code = (int) $error->getCode();
        $status = in_array($code, [401, 403, 405, 422, 503], true) ? $code : 503;
        $reference = bin2hex(random_bytes(8));
        $cause = $error->getPrevious() ?? $error;
        // Never log arbitrary messages, stacks, credentials, DNI, URLs or SQL.
        $kind = $cause instanceof ParseError ? 'PHP_PARSE_ERROR'
            : ($cause instanceof Error ? 'PHP_ERROR'
                : ($cause instanceof mysqli_sql_exception ? 'DB_ERROR' : 'EXCEPTION'));
        $reason = in_array($cause->getMessage(), [
            'UC004_DEV_FLAG_OFF', 'SESSION_REQUIRED', 'METHOD_NOT_ALLOWED', 'INVALID_ROUTE',
            'UC004_VIEW_FILE_UNAVAILABLE', 'UC004_VIEW_CLASS_UNAVAILABLE',
            'INTRA_LEGACY_DB_CREDENTIALS_NOT_SEPARATE', 'INTRA_LEGACY_DB_INCOMPLETE',
            'INTRA_LEGACY_DB_INVALID', 'INTRA_LEGACY_DB_ENVIRONMENT',
            'INTRA_LEGACY_DB_PRIVATE_CONFIG_UNAVAILABLE', 'INTRA_LEGACY_DB_PRIVATE_CONFIG_INVALID',
        ], true) ? $cause->getMessage() : 'UNSPECIFIED';
        error_log("INTRA_UC004_INITIAL_VIEW_FAIL ref={$reference} stage={$stage} http={$status} kind={$kind} reason={$reason}");
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('X-UC004-Reference: ' . $reference);
        // Preserve the existing error notification hook when it is available.
        try {
            require_once dirname(__DIR__) . '/inc/missatgesError.php';
            missatgeError($status);
        } catch (Throwable $ignored) {
            echo '<div role="alert">No es pot carregar Generar factura abans de pagar.</div>';
        }
        echo '<p class="text-centrat">Referència: ' . $reference . '</p>';
    }
    exit;
}

// CUR-010 has its own authenticated read channel. A partial release of
// the invoice or mail modules must not prevent consulting course states.
if (($_GET['url']??null)!=='/cursos/previ-inici-cursos/estat-cursos/') {
    require_once $root . '/app/Uc001ReadChannelGate.php';
    require_once $root . '/app/Uc001InvoicePageView.php';
    require_once $root . '/app/SifInvoiceReadContext.php';
    require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
    require_once $root . '/app/inc/missatgesError.php';
}

try {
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
        $confirmationAuthorized = false;
        $previewCsrf = null;
        try {
            require_once $app . '/CourseStatusPreviewBridge.php';
            require_once $app . '/CourseStatusExecutionBridge.php';
            $confirmationAuthorized = CourseStatusExecutionBridge::canRender($user);
            if (CourseStatusExecutionBridge::renderEditAuthorized() && ($confirmationAuthorized || CourseStatusPreviewBridge::available())) {
                require_once $app . '/IntranetMutationCsrf.php';
                $previewCsrf = IntranetMutationCsrf::token('course_state');
            }
        } catch (Throwable $dependencyError) {
            // A missing mutation dependency never removes the read ACL or
            // authorizes a write. Keep the independently authenticated view.
            $confirmationAuthorized=false;
            $previewCsrf=null;
            error_log('INTRA_CUR010_INITIAL_MUTATION_DEPENDENCY class='.get_class($dependencyError));
        }
        session_write_close();
        // #2191 supplies the one canonical reader. Do not silently restore legacy SQL.
        if (!is_file($app . '/CourseStatusReader.php') || !is_file($app . '/ajax/cursos/buscarCursos.php')) {
            throw new RuntimeException('COURSE_STATUS_DEPENDENCY_REQUIRED', 503);
        }
        // The read-only workspace does not bootstrap the historic Intranet
        // object (Moodle, SMTP, other writers), including when a gate is off.
        require_once $app . '/ConnexioWeb.php';
        require_once $app . '/CourseStatusReader.php';
        require_once $app . '/CourseStatusView.php';
        $web = new ConnexioWeb();
        try {
            $web->connectarBD();
            $html=CourseStatusView::render(CourseStatusReader::options($web),$previewCsrf,$confirmationAuthorized,null,
                $confirmationAuthorized && CourseStatusExecutionBridge::renderRecoveryAuthorized(),
                $confirmationAuthorized ? CourseStatusExecutionBridge::renderCancellationDiagnostic() : null);
        } finally {
            if (isset($web->connexio) && $web->connexio instanceof mysqli) $web->desconectarBD();
        }
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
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
    if (($_GET['url']??null)==='/cursos/previ-inici-cursos/estat-cursos/') {
        $reference=bin2hex(random_bytes(8));
        error_log('INTRA_CUR010_INITIAL_VIEW_FAIL ref='.$reference.' status='.$status.' class='.get_class($error));
        header('X-Course-Status-Reference: '.$reference);
        echo '<p role="alert">No s’ha pogut carregar Estat dels cursos. Referència: '.$reference.'</p>';
        exit;
    }
    missatgeError($status);
}
