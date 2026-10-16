<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
try {
    $configuredRoot = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot = is_string($configuredRoot) ? realpath($configuredRoot) : false;
    if ($codeRoot === false || !str_starts_with($codeRoot, '/')) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    foreach (['CourseCheckoutToken.php', 'inc/ExistingCoursePaymentAccess.php',
        'inc/PrismaPayUrls.php', 'inc/WebDatabaseConfig.php'] as $dependency) {
        if (!is_file($codeRoot . '/' . $dependency) || !is_readable($codeRoot . '/' . $dependency)) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        }
    }
    require_once $codeRoot . '/inc/ExistingCoursePaymentAccess.php';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 405);
    }
    // The source modal is /alumnes/mostrar-alumne/, not a new fiscal role.
    // open() reauthenticates and checks the current page permission.
    if (!is_file(__DIR__ . '/LegacyInvoiceReadContext.php')) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    require_once __DIR__ . '/LegacyInvoiceReadContext.php';
    LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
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
