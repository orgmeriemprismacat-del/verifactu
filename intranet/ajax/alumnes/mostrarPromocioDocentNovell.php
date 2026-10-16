<?php

declare(strict_types=1);

/**
 * UC-111: read-only student promotion summary for authorized intranet staff.
 * Prepared endpoint: disabled by default, no automatic public/UI cutover.
 * Adapted from codi-drive/intranet-actual/ajax/alumnes/mostrarPromocioDocentNovell.php.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (!filter_var(getenv('SIF_NOVICE_PROMOTION_UI_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'NOVICE_PROMOTION_UI_DISABLED']);
    return;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
    return;
}

$intranetRoot = dirname(__DIR__, 2);
$user = null;
$intranet = null;

try {
    require_once $intranetRoot . '/LegacyInvoiceReadContext.php';
    require_once $intranetRoot . '/LegacyInvoiceMutationAuthorization.php';
    require_once $intranetRoot . '/SifAuthenticatedActor.php';

    // Reject cross-origin requests before opening either intranet or SIF data.
    LegacyInvoiceMutationAuthorization::assertSameOrigin();

    // Reuse the canonical session revalidation and actual apartats ACL, rather
    // than promoting the historic unrestricted-unserialize UC-111 context.
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
    SifAuthenticatedActor::fromUser($user);

    $expectedCsrf = (string) ($_SESSION['csrf_alumnes_lifecycle'] ?? '');
    $receivedCsrf = $_POST['csrfToken'] ?? null;
    if ($expectedCsrf === '' || !is_string($receivedCsrf)
        || !hash_equals($expectedCsrf, $receivedCsrf)) {
        throw new RuntimeException('Invalid CSRF', 403);
    }

    $rawIdentity = $_POST['dni'] ?? null;
    if (!is_string($rawIdentity)) {
        throw new InvalidArgumentException('Invalid identity', 422);
    }
    $identity = trim($rawIdentity);
    if ($identity === '' || strlen($identity) > 30
        || preg_match('/^[[:alnum:]. _-]+$/uD', $identity) !== 1) {
        throw new InvalidArgumentException('Invalid identity', 422);
    }

    // Fail closed when PAY/SIF is not mounted locally in this environment.
    // Do not silently fall back to a production path or another environment.
    $configuredRoot = trim((string) (getenv('SIF_APP_ROOT') ?: ''));
    $sifRoot = $configuredRoot === '' ? false : realpath($configuredRoot);
    if ($sifRoot === false || !is_dir($sifRoot)
        || !is_file($sifRoot . '/src/autoload.php')
        || !is_file($sifRoot . '/config/sif.php')) {
        throw new RuntimeException('SIF read bridge unavailable', 503);
    }

    require_once $sifRoot . '/src/autoload.php';
    $config = require $sifRoot . '/config/sif.php';
    $db = Prisma\Sif\Database\ConnectionFactory::make($config);
    $summary = (new Prisma\Sif\Service\NovicePromotionStudentSummaryService())
        ->byIdentity($db, $identity);

    echo json_encode(
        ['ok' => true] + $summary,
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 422], true) ? $code : 503;
    http_response_code($status);
    $label = match ($status) {
        401 => 'SESSION_REQUIRED',
        403 => 'FORBIDDEN',
        422 => 'INVALID_REQUEST',
        default => 'PROMOTION_SUMMARY_UNAVAILABLE',
    };
    echo json_encode(['ok' => false, 'error' => $label]);
} finally {
    if (class_exists('LegacyInvoiceReadContext', false)) {
        LegacyInvoiceReadContext::persist($user, $intranet);
    }
}
