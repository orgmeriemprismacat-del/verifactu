<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/inc/CampusPaymentSession.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('UC107_RECOVERY_METHOD_NOT_ALLOWED', 405);
    }
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])
        && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin') {
        throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 403);
    }
    $root = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot = is_string($root) ? realpath($root) : false;
    if ($codeRoot === false || !str_starts_with($codeRoot, '/')) {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
    }
    foreach ([
        'CourseCheckoutToken.php',
        'inc/ExistingCoursePaymentAccess.php',
        'inc/Uc107ConfirmationRecovery.php',
        'inc/Uc107ConfirmationTokenV2.php',
        'inc/PrismaPayUrls.php',
        'inc/WebDatabaseConfig.php',
    ] as $file) {
        if (!is_file($codeRoot . '/' . $file) || !is_readable($codeRoot . '/' . $file)) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
        }
    }
    require_once $codeRoot . '/inc/ExistingCoursePaymentAccess.php';
    require_once $codeRoot . '/inc/Uc107ConfirmationRecovery.php';

    // Moodle session, username and origin are all server-owned.
    $username = CampusPaymentSession::open();
    $db = ExistingCoursePaymentAccess::connect();
    try {
        $url = Uc107ConfirmationRecovery::forStudent(
            $db, $username, $_GET['idInsc'] ?? null
        );
    } finally {
        $db->close();
    }
    echo json_encode(['ok'=>true, 'url'=>$url], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    http_response_code(in_array($status, [401,403,405,409], true) ? $status : 503);
    // Neither student identity nor an enrollment's existence is disclosed.
    echo '{"ok":false,"message":"No es pot recuperar aquest comprovant. Consulta secretaria."}';
}
