<?php

// Consolidation boundary; cutover and dependencies remain pending.
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, no-store, max-age=0");
http_response_code(503);
echo json_encode(["ok"=>false,"status"=>"UNAVAILABLE","message"=>"Servei temporalment no disponible."]);
return;


$root = dirname(__DIR__, 2);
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

require_once $root . '/Uc002PaymentAccess.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalApiClient.php';
require_once $root . '/SifPaymentWorkspace.php';
require_once $root . '/SifPaymentCommandResult.php';

try {
    [$actorId, $roles] = Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE, $_SERVER);
    $input = Uc002PaymentAccess::readJson((string) file_get_contents('php://input', false, null, 0, 16385), (string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    $client = new SifInternalApiClient();
    $action = strtoupper(trim((string) ($input['action'] ?? 'REGISTER_PAYMENT')));

    if ($action === 'ISSUE_AND_PAY') {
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

        // A first manual fraction without valid invoice coverage MUST use
        // the separately verified UC-023 fiscal issuer. The generic
        // ISSUE_AND_PAY contract cannot prove a bank receipt, freeze course
        // net coverage or safely issue only the uncovered fraction.
        if (($input['is_installment'] ?? false) === true
            || ($draft['allocation_type'] ?? null) === 'INSTALLMENT_PAYMENT'
            || ($draft['invoice_payload']['payment']['allocation_type'] ?? null) === 'INSTALLMENT_PAYMENT'
        ) {
            throw new LogicException(
                'Primera fracció sense factura: cal emissor fiscal UC-023 verificat, no ISSUE_AND_PAY genèric',
                409
            );
        }

        $invoicePayload = $draft['invoice_payload'];
        $invoicePayload['emesa_abans_cobrament'] = 0;
        $initialPayment = SifPaymentWorkspace::buildInitialPayment(
            $input,
            $actorId,
            (string) ($draft['allocation_type'] ?? 'INVOICE_PAYMENT')
        );

        $response = SifPaymentCommandResult::execute(fn (): array => $client->issueInvoiceWithPayment(
            $actorId,
            $roles,
            $invoicePayload,
            $initialPayment
        ));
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
    if (!is_int($viewStatus) || $viewStatus < 200 || $viewStatus >= 300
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

        $paymentInput = [
            'idempotency_key' => 'INTRANET|COMPENSACIO|COMMAND:' . $commandId,
            'amount' => $decision['amount'],
            'movement_date' => (string) ($input['movement_date'] ?? ''),
            'notes' => trim((string) ($input['notes'] ?? '')),
            'correlation_id' => $commandId,
        ];
        $targetEnrollmentId = (int) ($input['target_enrollment_id'] ?? 0);
        if ($targetEnrollmentId > 0) {
            $paymentInput['target_enrollment_id'] = $targetEnrollmentId;
        }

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

    $response = SifPaymentCommandResult::execute(
        $command,
        static function () use ($client, $actorId, $roles, $uuidFactura): array {
            $fresh = $client->viewInvoice($actorId, $roles, $uuidFactura);
            $status = $fresh['_http_status'] ?? null;
            if (!is_int($status) || $status < 200 || $status >= 300
                || ($fresh['ok'] ?? null) !== true
                || ($fresh['invoice']['uuid_factura'] ?? null) !== $uuidFactura
            ) {
                throw new RuntimeException('No es pot rellegir la factura SIF', 502);
            }
            return ['ok' => true, 'can_register_payment' => true] + SifPaymentWorkspace::projectInvoiceView($fresh);
        }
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
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'mutation_performed' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut executar el cobrament SIF'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

