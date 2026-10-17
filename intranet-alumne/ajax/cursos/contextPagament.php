<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
try {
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
    $configured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $root = is_string($configured) ? realpath($configured) : false;
    $portalRoot = realpath(dirname(__DIR__, 2));
    $configuredPublicRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $publicRoot = is_string($configuredPublicRoot) && $configuredPublicRoot !== ''
        ? realpath($configuredPublicRoot) : false;
    if (($configuredPublicRoot !== null && $configuredPublicRoot !== ''
            && $publicRoot === false)
        || $root === false || !str_starts_with($root, '/')
        || $portalRoot === false || $root === $portalRoot
        || str_starts_with($root, $portalRoot . '/')
        || ($publicRoot !== false && ($root === $publicRoot
            || str_starts_with($root, rtrim($publicRoot, '/') . '/')))
        || !is_file($root . '/inc/PrismaPayUrls.php')
        || !is_readable($root . '/inc/PrismaPayUrls.php')) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    // Resolve the actual helper, not only its private parent directory:
    // a symlink from WEB code into the public campus is not private.
    $payUrlsTarget = realpath($root . '/inc/PrismaPayUrls.php');
    if ($payUrlsTarget === false || $payUrlsTarget === $portalRoot
        || str_starts_with($payUrlsTarget, $portalRoot . '/')
        || ($publicRoot !== false && ($payUrlsTarget === $publicRoot
            || str_starts_with($payUrlsTarget, rtrim($publicRoot, '/') . '/')))) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    require_once $payUrlsTarget;
    CampusPaymentSession::open();
    echo json_encode(['ok' => true, 'payOrigin' => PrismaPayUrls::base()], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = $error->getCode();
    http_response_code(in_array($code, [401, 403, 405], true) ? $code : 503);
    echo '{"ok":false,"message":"Accedeix al campus per consultar el pagament."}';
}
