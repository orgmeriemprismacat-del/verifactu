<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
try {
    // Read-only Secretary navigation. Reject unsupported methods before
    // touching a session bootstrap, WEB configuration, or private token code.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 405);
    }
    // The source modal is /alumnes/mostrar-alumne/, not a new fiscal role.
    // Authenticate and check its existing permission before loading the
    // private WEB checkout bridge. No new Secretary role is introduced.
    $sessionHelper = __DIR__ . '/LegacyInvoiceReadContext.php';
    if (!is_file($sessionHelper) || !is_readable($sessionHelper)) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    require_once $sessionHelper;
    LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');

    $configuredRoot = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot = is_string($configuredRoot) ? realpath($configuredRoot) : false;
    $intranetRoot = realpath(__DIR__);
    $configuredPublicRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $publicRoot = is_string($configuredPublicRoot) && $configuredPublicRoot !== ''
        ? realpath($configuredPublicRoot) : false;
    if (($configuredPublicRoot !== null && $configuredPublicRoot !== ''
            && $publicRoot === false)
        || $codeRoot === false || !str_starts_with($codeRoot, '/')
        || $intranetRoot === false || $codeRoot === $intranetRoot
        || str_starts_with($codeRoot, $intranetRoot . '/')
        || ($publicRoot !== false && ($codeRoot === $publicRoot
            || str_starts_with($codeRoot, rtrim($publicRoot, '/') . '/')))) {
        // Resolve the true target; a symlink into the public intranet does
        // not become private merely because its configured path is outside.
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    $privateFiles = [];
    foreach (['CourseCheckoutToken.php', 'inc/ExistingCoursePaymentAccess.php',
        'inc/PrismaPayUrls.php', 'inc/WebDatabaseConfig.php'] as $dependency) {
        // Even if codeRoot is private, an individual required PHP file may
        // symlink back into the public intranet. Resolve each target before
        // loading any of the shared payment bridge.
        $target = realpath($codeRoot . '/' . $dependency);
        if ($target === false || !is_file($target) || !is_readable($target)
            || $target === $intranetRoot
            || str_starts_with($target, $intranetRoot . '/')
            || ($publicRoot !== false && ($target === $publicRoot
                || str_starts_with($target, rtrim($publicRoot, '/') . '/')))) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        }
        $privateFiles[$dependency] = $target;
    }
    require_once $privateFiles['inc/ExistingCoursePaymentAccess.php'];
    $url = null;
    if (isset($_GET['idInsc'])) {
        $id = ExistingCoursePaymentAccess::idpag($_GET['idInsc']);
        $db = ExistingCoursePaymentAccess::connect();
        try { $url = ExistingCoursePaymentAccess::secretaryLink($db, $id); }
        finally { $db->close(); }
    }
} catch (Throwable $error) {
    $code = $error->getCode();
    http_response_code(in_array($code, [401, 403, 405, 409], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('No es pot obtenir l’enllaç de pagament amb aquesta sessió o inscripció.');
}
$html = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Enllaç de pagament · PrisMa</title></head>
<body><main><h1>Enllaç de pagament del curs</h1><p><a href="/confirmacio-matricula.php">Recuperar un comprovant de confirmació V2 (secretaria)</a></p>
<form method="get"><label>Inscripció <input name="idInsc" inputmode="numeric" pattern="[1-9][0-9]*" required></label><button>Obtenir l’enllaç</button></form>
<?php if ($url !== null): ?><p>Facilita aquest enllaç a l’alumne. Si caduca, el pots tornar a obtenir.</p><p><a href="<?= $html($url) ?>" rel="noreferrer"><?= $html($url) ?></a></p><?php endif; ?>
</main></body></html>
