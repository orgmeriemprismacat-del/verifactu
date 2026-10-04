<?php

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

require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalApiClient.php';
require_once $root . '/SifPaymentWorkspace.php';

$user = null;
$intranet = null;

try {
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/pagaments/');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        throw new InvalidArgumentException('JSON no vàlid', 400);
    }

    $uuidFactura = strtolower(trim((string) ($payload['uuid_factura'] ?? '')));
    if (preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
        $uuidFactura
    ) !== 1) {
        throw new InvalidArgumentException('UUID de factura no vàlid', 422);
    }

    $response = (new SifInternalApiClient())->viewInvoice(
        $actorId,
        $roles,
        $uuidFactura
    );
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

    $workspace = SifPaymentWorkspace::projectInvoiceView($response);
    $workspace['ok'] = true;
    $workspace['mutation_contract'] = [
        'existing_invoice' => 'registerPayment',
        'invoice_before_payment' => 'registerPayment_only',
        'overpayment' => 'UC-104',
        'reallocation' => 'UC-105',
        'tpv' => 'reconcile_first',
        'credit' => 'specific_compensation',
    ];

    http_response_code(200);
    echo json_encode(
        $workspace,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut carregar el detall econòmic SIF'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
