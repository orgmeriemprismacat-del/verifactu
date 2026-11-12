<?php

declare(strict_types=1);

// Original pending validation screen. History has its own route and apartats ACL.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$renderBufferLevel = ob_get_level();

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('INTRA_DISCOUNTS_METHOD_UNAVAILABLE', 405);
    }
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    require_once dirname(__DIR__) . '/IntranetDiscountSectionAccess.php';
    [$actor] = IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'READ');
    $canWrite = false;
    try {
        IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'WRITE');
        $canWrite = true;
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 403) throw $error;
    }
    $_SESSION['dev_seen_at'] = time();
    require_once dirname(__DIR__) . '/DiscountValidationQueueReader.php';
    $page = [
        'actor_scope'=>hash('sha256', $actor), 'can_write'=>$canWrite,
        'validation_tables'=>true,
        'csrf_pending'=>DiscountValidationQueueReader::csrfToken(),
        'documentary_read'=>false, 'documentary_write'=>false,
    ];
    // These tokens grant no operation. Each POST rechecks the live apartats ACL,
    // runtime gate and, for documents/projection, its independent SIF case grant.
    foreach ([
        'csrf_usoc'=>'csrf_validar_descomptes',
        'csrf_novice'=>'csrf_validar_docent_novell',
        'csrf_evidence'=>'csrf_uc020b_evidence',
    ] as $key=>$sessionKey) {
        if (!is_string($_SESSION[$sessionKey] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $_SESSION[$sessionKey]) !== 1) {
            $_SESSION[$sessionKey] = bin2hex(random_bytes(32));
        }
        $page[$key] = $_SESSION[$sessionKey];
    }
    require_once dirname(__DIR__) . '/UC116SecretaryAccess.php';
    $page['csrf_lookup'] = UC116SecretaryAccess::csrf();
    try {
        UC116SecretaryAccess::assertEnabled();
        require_once dirname(__DIR__) . '/UC020bSecretaryEvidenceGate.php';
        UC020bSecretaryEvidenceGate::assertEnabled();
        $page['documentary_read'] = true;
        $page['documentary_write'] = $canWrite
            && getenv('SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED') === '1';
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 503) throw $error;
        // Pending rows remain visible when the document service is unavailable.
    }
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401,403,405,503], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    error_log('INTRA_DISCOUNTS_ENTRY_FAILED code=' . $code . ' class=' . get_class($error));
    echo match ($code) {
        401 => 'La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.',
        403 => 'No tens permís de consulta a l’apartat Validar descomptes. Revisa els rols de visualització a Gestionar accessos.',
        default => 'No es pot carregar la validació de descomptes. Revisa el registre INTRA_DISCOUNTS_ENTRY_FAILED del servidor.',
    };
    return;
}

try {
    require_once dirname(__DIR__) . '/IntranetDiscountValidationView.php';
    require_once dirname(__DIR__) . '/IntranetDevHome.php';
    require_once dirname(__DIR__) . '/IntranetDevAccess.php';
    $content = IntranetDiscountValidationView::render($page);
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || preg_match('/^[a-f0-9]{64}$/D', $logoutCsrf) !== 1) {
        throw new RuntimeException('INTRA_DISCOUNTS_SESSION_REQUIRED', 401);
    }
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render($reader, $user, '',
            '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">',
            null, ['route'=>IntranetDiscountSectionAccess::ROUTE, 'content'=>$content]);
    } finally {
        try { $reader->desconectarBD(); } catch (Throwable $ignored) {}
    }
    IntranetDevAccess::renderDiscountPortal($shell, $page);
} catch (Throwable $error) {
    while (ob_get_level() > $renderBufferLevel) ob_end_clean();
    error_log('INTRA_DISCOUNTS_SHELL_FAILED: ' . get_class($error));
    http_response_code(in_array((int)$error->getCode(), [401,403], true) ? (int)$error->getCode() : 503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot carregar l’apartat de descomptes. Revisa el registre INTRA_DISCOUNTS_SHELL_FAILED del servidor.';
}
