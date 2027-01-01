<?php

declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver;
use Prisma\Sif\Service\PrismaStudentCourseCheckoutService;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Service\UsocCommercialStager;
use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$courseIntentPhase = 'BOOTSTRAP';
$courseIntentStartedAt = hrtime(true);
$courseIntentTimingId = null;
$courseIntentTimingMarks = [];
$logSlowCourseIntent = static function (int $status) use (
    &$courseIntentTimingId, &$courseIntentTimingMarks, &$courseIntentPhase, $courseIntentStartedAt
): void {
    // Only the authenticated request ID and fixed phases/counters enter
    // this log. No fiscal data, IDs of students, payload, SQL or secrets.
    if ($courseIntentTimingId === null) {
        return;
    }
    $elapsedMs = (int) round((hrtime(true) - $courseIntentStartedAt) / 1000000);
    if ($elapsedMs < 5000) {
        return;
    }
    $record = 'UC014_SIF_COURSE_INTENT_TIMING request_id=' . $courseIntentTimingId
        . ' phase=' . $courseIntentPhase . ' status=' . $status . ' total_ms=' . $elapsedMs;
    foreach (['auth_at_ms', 'web_at_ms', 'create_at_ms'] as $mark) {
        if (isset($courseIntentTimingMarks[$mark])) {
            $record .= ' ' . $mark . '=' . $courseIntentTimingMarks[$mark];
        }
    }
    error_log($record);
};
try {
    // Bootstrap failures are server errors, never publicly exposed PHP paths.
    $bootstrap = dirname(__DIR__, 3) . '/src/autoload.php';
    $configPath = dirname(__DIR__, 3) . '/config/sif.php';
    if (!is_file($bootstrap) || !is_file($configPath)) {
        throw new \RuntimeException('REDSYS_COURSE_INTENT_DEPENDENCY_UNAVAILABLE');
    }
    @require $bootstrap;

    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
        return;
    }

    // Read at most one byte above the accepted limit, not an unbounded body.
    $rawBody = file_get_contents('php://input', false, null, 0, 65537);
    // Limit signed internal input before opening a DB or claiming HMAC replay.
    // Billing confirmation contains structured address/consent details, so it
    // has a larger bound than the two-identifier course-status request.
    if (!is_string($rawBody) || strlen($rawBody) > 65536) {
        JsonResponse::send(['ok' => false, 'error' => 'Invalid request body'], 400);
        return;
    }

    $config = @require $configPath;
    $courseIntentPhase = 'CONNECT_SIF_DB';
    $sifDb = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $courseIntentPhase = 'AUTHENTICATE_INTERNAL_API';
    $actor = (new InternalApiAuthenticator(
        $sifDb,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internalApi['redsys_course_intent_signed_path'] ?? '/api/redsys/course-intent.php')
    );

    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role is required');
    }

    if (in_array(getenv('SIF_ENV'), ['development', 'production'], true)
        && is_string($actor['request_id'] ?? null)
        && preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $actor['request_id']) === 1) {
        $courseIntentTimingId = $actor['request_id'];
        $courseIntentTimingMarks['auth_at_ms'] = (int) round((hrtime(true) - $courseIntentStartedAt) / 1000000);
    }

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    // The read-only status API already owns the canonical course IDPAG parser.
    // Reuse its exact numeric identity contract BEFORE opening legacy data.
    // This is additional boundary defence, not a replacement for the
    // course service validation controlled by UC-116.
    $idpag = RedsysCoursePaymentStatusService::requireCanonicalIdpag($payload['idpag'] ?? null);

    // Never connect to legacy data for an unauthenticated/invalid request.
    // CONNECT_WEB_DB is only the legacy PDO connection. Later PHP errors
    // must not be mistaken for an unavailable WEB database.
    $courseIntentPhase = 'CONNECT_WEB_DB';
    $legacyDb = ConnectionFactory::makePayCheckoutWebReader($config, $actor, 'CURS', 'intent');
    $courseIntentTimingMarks['web_at_ms'] = (int) round((hrtime(true) - $courseIntentStartedAt) / 1000000);

    $courseIntentPhase = 'INIT_BANK_INTENT_SERVICE';
    $intentService = new RedsysPaymentIntentService(
        new RedsysPaymentIntentRepository(),
        new UuidGenerator()
    );

    $courseIntentPhase = 'INIT_PRISMA_STUDENT_SERVICE';
    $studentCheckout = new PrismaStudentCourseCheckoutService(
        new LegacyPrismaStudentHistoryRepository(),
        new PrismaStudentDiscountPolicy(),
        $intentService,
        new UuidGenerator()
    );

    $courseIntentPhase = 'INIT_USOC_SERVICES';
    $usocPrices = new LegacyUsocPriceSnapshotResolver();
    $usocPayloads = new LegacyUsocInvoicePayloadBuilder();
    $usocCommercialStager = new UsocCommercialStager(new UuidGenerator());

    $courseIntentPhase = 'INIT_COURSE_SERVICE';
    $service = new RedsysCoursePaymentIntentService(
        new LegacyCourseSnapshotRepository(),
        $intentService,
        new RedsysDsOrderGenerator(),
        $studentCheckout,
        new LegacyPrismaStudentPriceSnapshotResolver(),
        usocPrices: $usocPrices,
        usocPayloads: $usocPayloads,
        usocCommercialStager: $usocCommercialStager
    );

    if (getenv('SIF_ENV') === 'production' && getenv('SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED') === '1'
        && !\Prisma\Sif\Service\PaymentAccessOtpService::courseProductionEnabled()) {
        throw SifException::unavailable('Course payment access not qualified');
    }
    $courseIntentPhase = 'CREATE_SIF_INTENT';
    $courseIntentTimingMarks['create_at_ms'] = (int) round((hrtime(true) - $courseIntentStartedAt) / 1000000);
    $createIntent = fn() => $service->createForPayCheckout($sifDb, $legacyDb, [
        'idpag' => $idpag,
        'requested_amount' => $payload['requested_amount'] ?? null,
        'terminal' => $payload['terminal'] ?? null,
        'billing_confirmation' => $payload['billing_confirmation'] ?? null,
        // Server-owned: HMAC request ID was claimed; never read this marker from JSON.
        'fresh_checkout' => true,
        'created_by' => (string) ($actor['actor_id'] ?? 'pay-prisma-cat'),
    ], (int) ($config['redsys']['course_intent_ttl_seconds'] ?? 1800));
    $intent=\Prisma\Sif\Service\AcademicIdentityCheckoutFence::withPayProof(
        $sifDb,$legacyDb,$idpag,$payload['billing_confirmation']['academic_identity']??null,
        fn() => \Prisma\Sif\Service\PaymentAccessOtpService::courseEnabled()
            ? (new \Prisma\Sif\Service\PaymentAccessOtpService($sifDb,$legacyDb,$config))->withCheckoutProof(
                $idpag,$payload['billing_confirmation']['payment_access']??null,$createIntent)
            : $createIntent()
    );
    \Prisma\Sif\Service\RedsysDeferredLaunchEgress::assertLegacyResponse($sifDb,$intent);
    $logSlowCourseIntent(200);
    JsonResponse::send(['ok'=>true,'intent'=>$intent]);
} catch (\Throwable $exception) {
    // Preserve deliberate authorization/validation conflicts but never leak
    // SQL, configuration, exception messages or hosting paths on 5xx.
    $clientError = $exception instanceof SifException
        && $exception->getCode() >= 400 && $exception->getCode() < 500;
    $status = $clientError ? $exception->getCode()
        : ($exception instanceof SifException
            && $exception->getCode() >= 500 && $exception->getCode() < 600
            ? $exception->getCode() : 500);
    // Diagnostic-only: a strict allowlist prevents confidential SQL, fiscal
    // data or request content from appearing in PHP error logs.
    if ($status >= 500 || ($status === 409 && $courseIntentPhase === 'CREATE_SIF_INTENT')) {
        // Exact-code allowlist only. Unknown messages, SQL and identities
        // never enter logs; no business gate or response contract is relaxed.
        $reason = $exception instanceof SifException
            ? (class_exists(\Prisma\Sif\Service\CourseIntentDiagnosticReason::class)
                ? \Prisma\Sif\Service\CourseIntentDiagnosticReason::fromMessage($exception->getMessage())
                : 'SIF_BUSINESS_REJECTION')
            : ($exception instanceof \PDOException ? 'DATABASE_FAILURE' : 'INTERNAL_FAILURE');

        // Use the exception message ONLY to select a fixed diagnostic code.
        // Never log its raw text, SQL, absolute path, tokens or bank details.
        $source = '';
        if ($exception instanceof \Error && $status >= 500) {
            $message = $exception->getMessage();
            $reason = match (true) {
                str_starts_with($message, 'Class ') && str_ends_with($message, ' not found')
                    => 'PHP_CLASS_UNAVAILABLE',
                str_starts_with($message, 'Call to undefined method ')
                    => 'PHP_METHOD_UNAVAILABLE',
                str_starts_with($message, 'Unknown named parameter $')
                    => 'PHP_CONSTRUCTOR_ARGUMENT_MISMATCH',
                default => 'PHP_RUNTIME_ERROR',
            };
            $fileName = basename(str_replace('\\', '/', $exception->getFile()));
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,96}$/D', $fileName) === 1) {
                $source = ' source_file=' . $fileName
                    . ' source_line=' . max(0, (int) $exception->getLine());
            }
        }
        // For unmapped business conflicts AND service unavailability, log
        // only the PHP call site, never the trace or its arguments. The
        // SifException factories report their own file instead of the caller.
        if (($status === 409 || $status >= 500) && $exception instanceof SifException && $reason === 'SIF_BUSINESS_REJECTION') {
            $frame = $exception->getTrace()[0] ?? [];
            $originFile = $exception->getFile();
            $originLine = $exception->getLine();
            if (basename($originFile) === 'SifException.php'
                && ($frame['class'] ?? null) === SifException::class
                && in_array($frame['function'] ?? null, ['conflict', 'unavailable'], true)) {
                $originFile = (string) ($frame['file'] ?? $originFile);
                $originLine = (int) ($frame['line'] ?? $originLine);
            }
            $fileName = basename(str_replace('\\', '/', $originFile));
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,96}$/D', $fileName) === 1) {
                $source = ' source_file=' . $fileName
                    . ' source_line=' . max(0, $originLine);
            }
        }
        $requestId = (string) ($_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '');
        $safeRequestId = preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $requestId) === 1
            ? $requestId : 'invalid';
        // Only this authenticated DEV checkout conflict may include the
        // already canonical IDPAG (never actor, fiscal or bank data).
        $priorContext = $status === 409 && $courseIntentPhase === 'CREATE_SIF_INTENT'
            && class_exists(\Prisma\Sif\Service\CourseIntentDiagnosticReason::class)
            ? \Prisma\Sif\Service\CourseIntentDiagnosticReason::developmentPriorIntentContext(
                $reason, $idpag ?? null, getenv('SIF_ENV')
            ) : '';
        error_log('UC014_SIF_COURSE_INTENT_FAILED request_id=' . $safeRequestId
            . ' phase=' . $courseIntentPhase . ' reason=' . $reason
            . ' class=' . get_class($exception) . ' status=' . $status . $source . $priorContext);
    }
    $logSlowCourseIntent($status);
    if ($clientError && class_exists(JsonResponse::class, false)) {
        JsonResponse::fromThrowable($exception);
        return;
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $clientError ? $exception->getMessage() : 'REDSYS_COURSE_INTENT_UNAVAILABLE',
    ], JSON_INVALID_UTF8_SUBSTITUTE);
}
