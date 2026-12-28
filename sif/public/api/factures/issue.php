<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceIssuePayloadPolicy;
use Prisma\Sif\Service\InternalInvoiceIssueScopeResolver;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PaymentPayloadValidator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

$paymentAttempt = null;
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internalApi['invoice_issue_signed_path'] ?? '/api/factures/issue.php')
    );

    $decodedForAudit = json_decode($rawBody, true);
    if (is_array($decodedForAudit) && isset($decodedForAudit['payment'])) {
        $context = (new \Prisma\Sif\Service\PaymentAuditContextFactory())->build(
            $config, $actor, [], 'CREATE', 'SIF_API', 'UC086_INVOICE_WITH_PAYMENT'
        );
        $context['changeset'] = ['scope' => 'INVOICE_WITH_PAYMENT', 'execution_boundary' => 'ATOMIC'];
        $paymentAttempt = (new \Prisma\Sif\Service\PaymentActionGateway($db, new TransactionRunner($db),
            new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator())))->begin($context);
    }
    $issueConfig = $config['invoice_issue'] ?? [];
    $actor = (new InternalInvoiceIssueScopeResolver(
        (array) ($issueConfig['write_roles'] ?? [])
    ))->resolve($actor);

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    // This namespace belongs to the manual workspace command mutex,
    // reviewed fiscal proposal and durable closure, never the generic API.
    if (is_string($payload['idempotency_key']??null)
        && str_starts_with(strtoupper(trim($payload['idempotency_key'])),'INTRANET|INDEPENDENT|')) {
        throw SifException::conflict('Independent manual invoice requires the dedicated workspace');
    }

    $payload = (new InternalInvoiceIssuePayloadPolicy())->prepare($payload, $actor);

    $service = new InvoiceService(
        new TransactionRunner($db),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );

    $result = $paymentAttempt === null ? $service->issueInvoice($payload)
        : (new \Prisma\Sif\Service\PaymentActionGateway($db, new TransactionRunner($db),
            new \Prisma\Sif\Repository\PaymentActionEventRepository(new UuidGenerator())))->runStartedWithCommitHook(
                $paymentAttempt, fn (callable $complete): array => $service->issueInvoice($payload, $complete));
    JsonResponse::send($result);
} catch (SifException $exception) {
    $paymentAttempt?->fail($exception);
    JsonResponse::fromThrowable($exception);
} catch (\Throwable $exception) {
    $paymentAttempt?->fail($exception);
    JsonResponse::send(['ok' => false, 'error' => 'Internal server error'], 500);
}
