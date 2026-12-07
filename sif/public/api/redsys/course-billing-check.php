<?php

declare(strict_types=1);

// Signed, read-only PAY -> SIF billing continuity check. Never creates a
// payment intent, DS_ORDER, invoice, outbox entry or Redsys callback.
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\CourseInstallmentBillingContinuityGuard;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

try {
    $root = dirname(__DIR__, 3);
    if (!is_file($root . '/src/autoload.php') || !is_file($root . '/config/sif.php')) {
        throw new RuntimeException('SIF_BILLING_CHECK_DEPENDENCIES_UNAVAILABLE');
    }
    require_once $root . '/src/autoload.php';
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        JsonResponse::send(['ok' => false, 'error_code' => 'METHOD_NOT_ALLOWED'], 405);
        return;
    }
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192 || strlen($raw) < 2) {
        JsonResponse::send(['ok' => false, 'error_code' => 'INVALID_REQUEST'], 400);
        return;
    }
    $config = require $root . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $raw, 'POST', '/api/redsys/course-billing-check.php'
    );
    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role required');
    }
    $payload = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || !is_array($payload['billing'] ?? null)) {
        throw SifException::validation('Invalid billing continuity check');
    }
    $idpag = RedsysCoursePaymentStatusService::requireCanonicalIdpag($payload['idpag'] ?? null);
    $rawInsc = $payload['enrollment_id'] ?? null;
    if ((!is_int($rawInsc) && !is_string($rawInsc))
        || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $rawInsc) !== 1) {
        throw SifException::validation('Invalid billing enrollment identity');
    }
    $idInsc = (int) $rawInsc;

    // Never compare a caller-claimed enrollment with another IDPAG.
    // SIF's signed service actor cannot supply a browser-derived scope without
    // the independently stored WEB enrollment matching both identifiers.
    $web = ConnectionFactory::makeLegacy($config);
    $stmt = $web->prepare('SELECT ID FROM inscripcions WHERE ID = ? AND IDPAG = ? LIMIT 2');
    if (!$stmt instanceof PDOStatement || $stmt->execute([$idInsc, $idpag]) !== true
        || count($stmt->fetchAll(PDO::FETCH_ASSOC)) !== 1) {
        throw SifException::conflict('Course payment enrollment identity needs review');
    }
    $billing = FiscalRecipientIdentificationBoundary::normalizeForCheckout($payload['billing']);
    $result = (new CourseInstallmentBillingContinuityGuard())->check(
        $db, $idInsc, $idpag, $billing
    );
    JsonResponse::send(['ok' => true, 'status' => $result['status']], 200);
} catch (Throwable $error) {
    // No person, invoice, token, HMAC, SQL or original fiscal text in response.
    $reason = $error instanceof SifException
        && $error->getMessage() === CourseInstallmentBillingContinuityGuard::REVIEW_REASON
        ? 'COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED'
        : 'COURSE_BILLING_CHECK_UNAVAILABLE';
    $code = $reason === 'COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED' ? 409 : 503;
    JsonResponse::send(['ok' => false, 'error_code' => $reason], $code);
}
