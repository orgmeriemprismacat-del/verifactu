<?php
declare(strict_types=1);

// Authorized operator-only pilot: REAL invoice + COMPENSATION in ONE SIF tx.
// No browser authentication, wallet discovery, WEB projection or Redsys here.
// OFF by default; never an alternative to the WEB verified-holder checkout.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$fail = static function (int $status, string $code): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'code' => $code], JSON_THROW_ON_ERROR);
};
$root = dirname(__DIR__, 3);
if (($_SERVER['HTTP_HOST'] ?? null) !== 'pay-dev.prisma.cat'
    || !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
    || ($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST'
    || !is_file($root . '/config/load-runtime-secrets.php')) {
    $fail(503, 'UC029_REAL_CREDIT_RELEASE_PENDING');
    return;
}
try {
    require_once $root . '/config/load-runtime-secrets.php';
    require_once $root . '/src/Service/Uc069DevHttpGate.php';
    if (!\Prisma\Sif\Service\Uc069DevHttpGate::permits(
        $_SERVER, (string) getenv('SIF_ENV'), (string) getenv('SIF_DB_DSN'),
        (string) getenv('SIF_UC069_DEV_HTTP_RELEASE_ENABLED')
    ) || getenv('SIF_UC029_REAL_CREDIT_DEV_ENABLED') !== '1') {
        $fail(503, 'UC029_REAL_CREDIT_RELEASE_PENDING');
        return;
    }

    require_once $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new RuntimeException('UC029_REAL_DB_NOT_AUTHORIZED', 503);
    }

    $len = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (!is_string($len) || !ctype_digit($len) || (int) $len < 2 || (int) $len > 16384) {
        throw new InvalidArgumentException('UC029_INPUT_INVALID', 400);
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($raw) || strlen($raw) !== (int) $len) {
        throw new InvalidArgumentException('UC029_INPUT_INVALID', 400);
    }
    $internal = $config['internal_api'] ?? [];
    $signedPath = '/api/credits/settle-new-course-invoice.php';
    $actor = (new \Prisma\Sif\Service\InternalApiAuthenticator(
        $db, new \Prisma\Sif\Repository\InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', $signedPath);
    // Both the existing fiscal roles and the UC029-specific write roles are
    // mandatory. Mere possession of the WEB/portal key is not permission.
    $actor = (new \Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver(
        (array) ($config['invoice_before_payment']['write_roles'] ?? [])
    ))->resolve($actor);
    $role = (string) ($actor['invoice_before_payment_write_role'] ?? '');
    $allow = array_values(array_filter(array_map(
        static fn (string $value): string => strtoupper(trim($value)),
        explode(',', (string) getenv('SIF_UC029_REAL_CREDIT_WRITE_ROLES'))
    )));
    if ($role === '' || $allow === [] || !in_array(strtoupper($role), $allow, true)) {
        throw new RuntimeException('UC029_ROLE_DENIED', 403);
    }

    \Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator::assertRawJsonSelectionArray($raw);
    $json = json_decode($raw, true, 20, JSON_THROW_ON_ERROR);
    if (!is_array($json) || !is_array($json['credit'] ?? null)) {
        throw new InvalidArgumentException('UC029_CREDIT_REQUEST_INVALID', 422);
    }
    $invoice = \Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator::normalize($json);
    if ($invoice['action'] !== 'confirm'
        || $invoice['contract_version'] !== 'UC004-V2'
        || count($invoice['inscription_ids']) !== 1) {
        throw new InvalidArgumentException('UC029_CREDIT_ONLY_SINGLE_FISCAL_CONFIRM', 422);
    }
    $context = $invoice['context'];
    $context['actor_role'] = $role;
    $context['request_id'] = (string) ($actor['request_id'] ?? '');

    $legacyWeb = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
    $legacyIntra = \Prisma\Sif\Database\ConnectionFactory::makeLegacyIntranet($config);
    $fingerprints = new \Prisma\Sif\Service\PayloadIdempotencyValidator();
    $coverage = new \Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository();
    $invoiceSvc = new \Prisma\Sif\Service\InvoiceService(
        new \Prisma\Sif\Database\TransactionRunner($db),
        new \Prisma\Sif\Service\InvoicePayloadValidator(),
        new \Prisma\Sif\Repository\FiscalSequenceRepository(),
        new \Prisma\Sif\Repository\InvoiceRepository(
            new \Prisma\Sif\Domain\UuidGenerator(), new \Prisma\Sif\Domain\HashCalculator()
        ),
        null, null, $fingerprints, $coverage,
        new \Prisma\Sif\Repository\OperationalEventRepository(
            new \Prisma\Sif\Domain\UuidGenerator()
        )
    );
    $docs = $config['documents'] ?? [];
    $issuer = new \Prisma\Sif\Service\InvoiceBeforePaymentService(
        new \Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder(),
        $invoiceSvc,
        new \Prisma\Sif\Service\InvoiceBeforePaymentDocumentQueueService(
            new \Prisma\Sif\Database\TransactionRunner($db),
            new \Prisma\Sif\Repository\DocumentJobRepository(),
            (string) ($docs['generator_version'] ?? '')
        )
    );
    $preparation = new \Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService(
        new \Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository(),
        new \Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository(),
        new \Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler(),
        new \Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder(),
        $fingerprints
    );
    $commands = new \Prisma\Sif\Service\InvoiceBeforePaymentCommandService(
        $legacyWeb, $legacyIntra, $preparation, $issuer, $db, $coverage
    );
    $creditRepo = new \Prisma\Sif\Repository\CreditBalanceRepository(
        new \Prisma\Sif\Domain\UuidGenerator()
    );
    $creditSvc = new \Prisma\Sif\Service\CreditBalanceService(
        new \Prisma\Sif\Database\TransactionRunner($db),
        $creditRepo,
        new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(),
        new \Prisma\Sif\Service\CreditBalancePayloadBuilder(),
        new \Prisma\Sif\Service\PaymentPayloadValidator(),
        new \Prisma\Sif\Repository\PaymentRepository(
            new \Prisma\Sif\Domain\UuidGenerator(),
            new \Prisma\Sif\Domain\PaymentStatusCalculator()
        ),
        null,
        new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(
            new \Prisma\Sif\Domain\UuidGenerator()
        )
    );
    $result = (new \Prisma\Sif\Service\Uc029AtomicCourseCreditInvoiceCommand(
        $commands, $creditSvc, $creditRepo
    ))->confirmAndApply(
        $invoice['inscription_ids'], $invoice['entity_id'],
        (string) $actor['actor_id'], $invoice['expected_fingerprint'],
        $context, $json['credit']
    );
    \Prisma\Sif\Http\JsonResponse::send($result);
} catch (\Throwable $error) {
    // A failed or uncertain SIF transaction must never turn into a second
    // invoice or compensation via automatic fallback. The original
    // idempotency keys are mandatory on retries.
    $code = (int) $error->getCode();
    $fail(in_array($code, [400, 401, 403, 409, 422], true) ? $code : 503,
        'UC029_CREDIT_COMMAND_NOT_CONFIRMED');
}
