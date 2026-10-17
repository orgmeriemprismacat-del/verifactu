<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
try {
    // Reject a non-GET or cross-site request before loading any Moodle PHP.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 405);
    }
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin') {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 403);
    }
    $sessionHelper = dirname(__DIR__, 2) . '/inc/CampusPaymentSession.php';
    if (!is_file($sessionHelper) || !is_readable($sessionHelper)) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    require_once $sessionHelper;
    $configuredRoot = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot = is_string($configuredRoot) ? realpath($configuredRoot) : false;
    $portalRoot = realpath(dirname(__DIR__, 2));
    $configuredPublicRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $publicRoot = is_string($configuredPublicRoot) && $configuredPublicRoot !== ''
        ? realpath($configuredPublicRoot) : false;
    if (($configuredPublicRoot !== null && $configuredPublicRoot !== ''
            && $publicRoot === false)
        || $codeRoot === false || !str_starts_with($codeRoot, '/')
        || $portalRoot === false || $codeRoot === $portalRoot
        || str_starts_with($codeRoot, $portalRoot . '/')
        || ($publicRoot !== false && ($codeRoot === $publicRoot
            || str_starts_with($codeRoot, rtrim($publicRoot, '/') . '/')))) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    $privateFiles = [];
    foreach (['CourseCheckoutToken.php', 'inc/ExistingCoursePaymentAccess.php',
        'inc/Uc106VerifiedCampusAccess.php', 'inc/PrismaPayUrls.php',
        'inc/WebDatabaseConfig.php'] as $dependency) {
        $target = realpath($codeRoot . '/' . $dependency);
        if ($target === false || !is_file($target) || !is_readable($target)
            || $target === $portalRoot
            || str_starts_with($target, $portalRoot . '/')
            || ($publicRoot !== false && ($target === $publicRoot
                || str_starts_with($target, rtrim($publicRoot, '/') . '/')))) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        }
        $privateFiles[$dependency] = $target;
    }
    require_once $privateFiles['inc/Uc106VerifiedCampusAccess.php'];
    $principal = CampusPaymentSession::principal();
    $idpag = ExistingCoursePaymentAccess::idpag($_GET['idPag'] ?? null);
    // Browser-supplied tipusInsc/username/amount never select a payment product.
    $db = ExistingCoursePaymentAccess::connect();
    try {
        $url = Uc106VerifiedCampusAccess::link($db, $principal, $idpag);
    } finally {
        $db->close();
    }
    echo json_encode(['ok' => true, 'url' => $url], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 409], true) ? $code : 503);
    echo '{"ok":false,"message":"No es pot obrir aquest pagament. Torna als teus cursos o contacta amb secretaria."}';
}
