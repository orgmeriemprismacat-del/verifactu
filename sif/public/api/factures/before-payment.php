<?php

// UC-069: allow an explicitly reviewed DEV-only HTTP test path, never PRE/PROD.
// This preflight does NOT authorize fiscal data; the signed internal actor,
// preview fingerprint and fiscal confirmation evidence are still mandatory.
// Missing dependency or a disabled flag returns 503 BEFORE autoload and DB.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
$uc069GatePath = dirname(__DIR__, 3) . '/src/Service/Uc069DevHttpGate.php';
$uc069PrivateLoader = dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
$uc069Permitted = false;
try {
    // Private runtime values may be loaded from INI, not the Apache process.
    // The loader performs no DB connection. Require it only on the correct
    // local development host; every other host exits with 503.
    if (($_SERVER['HTTP_HOST'] ?? null) === 'pay-dev.prisma.cat'
        && in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
        && ($_SERVER['REQUEST_METHOD'] ?? null) === 'POST'
        && is_file($uc069PrivateLoader)
        && is_file($uc069GatePath)) {
        require_once $uc069PrivateLoader;
        require_once $uc069GatePath;
        $uc069Permitted = \Prisma\Sif\Service\Uc069DevHttpGate::permits(
            $_SERVER,
            (string) (getenv('SIF_ENV') ?: ''),
            (string) (getenv('SIF_DB_DSN') ?: ''),
            (string) (getenv('SIF_UC069_DEV_HTTP_RELEASE_ENABLED') ?: '')
        );
    }
} catch (\Throwable $ignored) {
    $uc069Permitted = false;
}
if (!$uc069Permitted) {
    http_response_code(503);
    echo json_encode([
        'ok' => false, 'status' => 'UNAVAILABLE',
        'code' => 'UC069_SIF_HTTP_RELEASE_PENDING',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver;
use Prisma\Sif\Service\InvoiceBeforePaymentCommandService;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentQueueService;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $sifDb = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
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
        (string) (
            $internalApi['invoice_before_payment_signed_path']
            ?? '/api/factures/before-payment.php'
        )
    );

    $writeConfig = $config['invoice_before_payment'] ?? [];
    $actor = (new InternalInvoiceBeforePaymentScopeResolver(
        (array) ($writeConfig['write_roles'] ?? [])
    ))->resolve($actor);

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    InvoiceBeforePaymentHttpInputValidator::assertRawJsonSelectionArray($rawBody);
    $validated = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    $contractVersion = $validated['contract_version'];
    $inscriptionIds = $validated['inscription_ids'];
    $entityId = $validated['entity_id'];
    $context = $validated['context'];
    // The client cannot supply a fiscal confirmation role or request ID.
    // These fields come from the independently authenticated/authorized
    // INTERNAL actor and do not change the commercial preview fingerprint.
    $context['actor_role'] = (string) ($actor['invoice_before_payment_write_role'] ?? '');
    $context['request_id'] = (string) ($actor['request_id'] ?? '');

    $legacyWebDb = ConnectionFactory::makeLegacy($config);
    $legacyIntranetDb = ConnectionFactory::makeLegacyIntranet($config);
    $fingerprints = new PayloadIdempotencyValidator();

    $preparation = new InvoiceBeforePaymentLegacyPreparationService(
        new InvoiceBeforePaymentSelectionRepository(),
        new InvoiceBeforePaymentBillingPartyRepository(),
        new InvoiceBeforePaymentServerPayloadAssembler(),
        new InvoiceBeforePaymentPayloadBuilder(),
        $fingerprints
    );

    $coverage = new InvoiceBeforePaymentCoverageRepository();

    $invoiceService = new InvoiceService(
        new TransactionRunner($sifDb),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        null,
        null,
        $fingerprints,
        $coverage,
        new OperationalEventRepository(new UuidGenerator())
    );

    $documentsConfig = $config['documents'] ?? [];
    $commands = new InvoiceBeforePaymentCommandService(
        $legacyWebDb,
        $legacyIntranetDb,
        $preparation,
        new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            $invoiceService,
            new InvoiceBeforePaymentDocumentQueueService(
                new TransactionRunner($sifDb),
                new DocumentJobRepository(),
                (string) ($documentsConfig['generator_version'] ?? '')
            )
        ),
        $sifDb,
        $coverage
    );

    $action = $validated['action'];

    if ($action === 'preview') {
        $preview = $commands->preview(
            $inscriptionIds,
            $entityId,
            (string) $actor['actor_id'],
            $context
        );
        unset($preview['payload']);
        $preview['contract_version'] = $contractVersion;
        JsonResponse::send($preview);
        return;
    }

    if ($action === 'confirm') {
        $confirmed = $commands->confirm(
            $inscriptionIds,
            $entityId,
            (string) $actor['actor_id'],
            $validated['expected_fingerprint'],
            $context
        );
        $confirmed['contract_version'] = $contractVersion;
        JsonResponse::send($confirmed);
        return;
    }

    throw SifException::validation('Unknown invoice-before-payment action');
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
