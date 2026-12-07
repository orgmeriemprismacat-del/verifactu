<?php

// Consolidation boundary; cutover and dependencies remain pending.
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, no-store, max-age=0");
http_response_code(503);
echo json_encode(["ok"=>false,"status"=>"UNAVAILABLE","boundary"=>"UC002_PRE_DISPATCH_503","command_confirmed"=>false,"mutation_performed"=>false,"recovery_required"=>false,"message"=>"Servei temporalment no disponible."]);
return;


$root = dirname(__DIR__, 3);
chdir($root);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

require_once $root . '/app/Uc002PaymentActionPolicy.php';
require_once $root . '/app/Uc002PaymentAccess.php';
require_once $root . '/app/IntranetMutationCsrf.php';
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/SifAuthenticatedActor.php';
require_once $root . '/app/SifInternalApiClient.php';
require_once $root . '/app/SifPaymentWorkspace.php';
require_once $root . '/app/SifPaymentCommandResult.php';
require_once $root . '/app/Uc002CreditApplicationInput.php';
require_once $root . '/app/Uc002PaymentFailureOutcome.php';

// Set immediately before the first possible remote fiscal/payment dispatch.
// A later controller exception cannot assert that the SIF rolled back.
$dispatchStarted = false;
try {
    [$actorId, $roles] = Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE, $_SERVER);
    $input = Uc002PaymentAccess::readJson((string) file_get_contents('php://input', false, null, 0, 16385), (string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    $action = Uc002PaymentActionPolicy::normalize($input);
    $client = new SifInternalApiClient();

    if ($action === 'ISSUE_AND_PAY') {
        // UC-023 owns initial manual invoice issuance. Do not require its
        // separate module for ordinary payments against an existing F1/A.
        // The module remains required for this action and fails closed
        // *before* any fiscal/payment dispatch when it is not integrated.
        $uc023GuardPath = $root . '/Uc023FirstFractionIssueGuard.php';
        if (!is_file($uc023GuardPath) || is_link($uc023GuardPath)) {
            throw new LogicException(
                'L\'emissió de la primera factura manual encara no està disponible',
                503
            );
        }
        require_once $uc023GuardPath;
        if (!class_exists('Uc023FirstFractionIssueGuard', false)) {
            throw new LogicException('No es pot validar l\'emissió de la primera factura manual', 503);
        }
        $draftId = strtolower(trim((string) ($input['draft_id'] ?? '')));
        if ($draftId === '') {
            throw new InvalidArgumentException(
                'La factura s’ha de preparar al servidor abans d’emetre i cobrar',
                422
            );
        }

        $drafts = $_SESSION['sif_payment_invoice_drafts'] ?? [];
        $draft = is_array($drafts) ? ($drafts[$draftId] ?? null) : null;
        if (!is_array($draft)
            || !is_array($draft['invoice_payload'] ?? null)
            || (int) ($draft['expires_at'] ?? 0) < time()
            || trim((string) ($draft['actor_id'] ?? '')) !== trim($actorId)
        ) {
            throw new InvalidArgumentException(
                'Esborrany fiscal absent, caducat o no autoritzat',
                422
            );
        }

        if (($draft['no_sif_invoice_confirmed'] ?? false) !== true) {
            throw new LogicException(
                'No es pot emetre: no s’ha acreditat que no existeixi una factura SIF',
                409
            );
        }

        Uc023FirstFractionIssueGuard::assertGenericIssueAllowed($input, $draft);

        $invoicePayload = $draft['invoice_payload'];
        $invoicePayload['emesa_abans_cobrament'] = 0;
        $initialPayment = SifPaymentWorkspace::buildInitialPayment(
            $input,
            $actorId,
            (string) ($draft['allocation_type'] ?? 'INVOICE_PAYMENT')
        );

        $dispatchStarted = true;
        $response = SifPaymentCommandResult::execute(fn (): array => $client->issueInvoiceWithPayment(
            $actorId,
            $roles,
            $invoicePayload,
            $initialPayment
        ), null, true);
        $status = (int) ($response['_http_status'] ?? 200);
        unset($response['_http_status']);

        if ($status >= 400 || $status === 0) {
            http_response_code($status >= 400 && $status <= 599 ? $status : 502);
            echo json_encode(
                $response + ['ok' => false],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            return;
        }

        unset($_SESSION['sif_payment_invoice_drafts'][$draftId]);
        $response['resolution'] = 'INVOICE_ISSUED_WITH_INITIAL_PAYMENT';
        $response['mutation_contract'] = 'issueInvoice(payment)';
        http_response_code(200);
        echo json_encode(
            $response,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    $uuidFactura = strtolower(trim((string) ($input['uuid_factura'] ?? '')));
    if (preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
        $uuidFactura
    ) !== 1) {
        throw new InvalidArgumentException('UUID de factura SIF no vàlid', 422);
    }

    $view = $client->viewInvoice($actorId, $roles, $uuidFactura);
    $viewStatus = $view['_http_status'] ?? null;
    unset($view['_http_status']);
    if (!is_int($viewStatus) || $viewStatus !== 200
        || ($view['ok'] ?? null) !== true
        || ($view['invoice']['uuid_factura'] ?? null) !== $uuidFactura
    ) {
        throw new RuntimeException('No es pot rellegir la factura SIF', 502);
    }

    $context = SifPaymentWorkspace::projectInvoiceView($view);
    $decision = SifPaymentWorkspace::decide($context, $input);

    if (($decision['mutation_allowed'] ?? false) !== true) {
        http_response_code(200);
        echo json_encode([
            'ok' => false,
            'mutation_performed' => false,
            'command_confirmed' => false,
            'recovery_required' => false,
            'boundary' => 'UC002_READONLY_DECISION',
            'resolution' => $decision['action'],
            'route' => $decision['route'] ?? null,
            'reason' => $decision['reason'] ?? null,
            'financial' => $context['financial'],
            'invoice_before_payment' => $context['invoice_before_payment'],
            'details' => $decision,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if (($decision['action'] ?? '') === 'APPLY_CREDIT') {
        $uuidCredit = strtolower(trim((string) ($input['uuid_credit'] ?? '')));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $uuidCredit
        ) !== 1) {
            throw new InvalidArgumentException(
                'Per compensar cal seleccionar un saldo SIF vàlid',
                422
            );
        }

        $commandId = strtolower(trim((string) ($input['command_id'] ?? '')));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $commandId
        ) !== 1) {
            throw new InvalidArgumentException('command_id ha de ser UUIDv4', 422);
        }

        // UC-002 adapter: strict optional enrollment identity and notes.
        // Never coerce "12junk" or JSON arrays into another person's funds.
        $paymentInput = Uc002CreditApplicationInput::build(
            $input,
            $commandId,
            $decision['amount']
        );

        $command = fn (): array => $client->applyCredit(
            $actorId,
            $roles,
            $uuidCredit,
            $uuidFactura,
            $paymentInput
        );
    } else {
        $paymentPayload = SifPaymentWorkspace::buildPaymentPayload(
            $context,
            $input,
            $actorId
        );
        if (($input['is_installment'] ?? false) === true) {
            $installmentModule = $root . '/SifInternalInstallmentClient.php';
            if (!is_file($installmentModule)) {
                throw new RuntimeException('El connector UC-023 encara no està integrat', 503);
            }
            require_once $installmentModule;
            $installmentClient = new SifInternalInstallmentClient();
            $command = fn (): array => $installmentClient->registerWorkspace(
                $actorId, $roles, $uuidFactura, $paymentPayload
            );
        } else {
            $command = fn (): array => $client->registerPayment(
                $actorId, $roles, $paymentPayload
            );
        }
    }

    $dispatchStarted = true;
    $response = SifPaymentCommandResult::execute(
        $command,
        static function () use ($client, $actorId, $roles, $uuidFactura): array {
            $fresh = $client->viewInvoice($actorId, $roles, $uuidFactura);
            $status = $fresh['_http_status'] ?? null;
            if (!is_int($status) || $status !== 200
                || ($fresh['ok'] ?? null) !== true
                || ($fresh['invoice']['uuid_factura'] ?? null) !== $uuidFactura
            ) {
                throw new RuntimeException('No es pot rellegir la factura SIF', 502);
            }
            return ['ok' => true, 'can_register_payment' => true] + SifPaymentWorkspace::projectInvoiceView($fresh);
        },
        // UC-006 returns a fiscal UUID and must prove it is this invoice.
        // Ordinary registerPayment may omit it but must never contradict it.
        ($decision['action'] ?? '') === 'APPLY_CREDIT',
        $uuidFactura
    );
    $status = (int) $response['_http_status'];
    unset($response['_http_status']);
    if ($status >= 400 || $status === 0) {
        http_response_code($status >= 400 && $status <= 599 ? $status : 502);
        echo json_encode(
            $response + ['ok' => false],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    $response['resolution'] = $decision['action'];
    $response['route'] = $decision['route'] ?? null;
    $response['invoice_before_payment'] = $context['invoice_before_payment'];

    http_response_code(200);
    echo json_encode(
        $response,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $exception) {
    $outcome = Uc002PaymentFailureOutcome::fromThrowable($exception, $dispatchStarted);
    $status = $outcome['_http_status'];
    unset($outcome['_http_status']);
    http_response_code($status);
    echo json_encode($outcome, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

