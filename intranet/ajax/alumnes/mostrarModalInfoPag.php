<?php

declare(strict_types=1);

// UC-002 F-123 read adapter prepared from audited codi-drive reference.
// KEEP DISABLED until page/ACL/CSRF/SIF HTTP/MySQL acceptance is signed off.
// No bypass flag: this boundary must not become public by configuration alone.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode([
    'ok' => false,
    'status' => 'UNAVAILABLE',
    'mutation_performed' => false,
    'message' => 'Consulta econòmica no disponible fins a la validació de la intranet.',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;

// Code below is staged for cutover review only and is unreachable as shipped.
$root = dirname(__DIR__, 2);
chdir($root);
header('Pragma: no-cache');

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
    $csrfSession = $_SESSION['csrf_alumnes_pagaments'] ?? null;
    $csrfReceived = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!is_string($csrfSession) || strlen($csrfSession) !== 64
        || !is_string($csrfReceived)
        || !hash_equals($csrfSession, $csrfReceived)
    ) {
        throw new RuntimeException('Token CSRF de pagaments no vàlid', 403);
    }
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
    if (!str_starts_with($contentType, 'application/json')) {
        throw new InvalidArgumentException('Content-Type ha de ser JSON', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) {
        throw new InvalidArgumentException('Petició massa gran', 413);
    }
    $payload = json_decode($raw, true);
    if (!is_array($payload) || !is_string($payload['uuid_factura'] ?? null)) {
        throw new InvalidArgumentException('Consulta de factura no vàlida', 422);
    }
    $uuidFactura = strtolower(trim($payload['uuid_factura']));
    if (preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
        $uuidFactura
    ) !== 1) {
        throw new InvalidArgumentException('UUID de factura SIF no vàlid', 422);
    }

    $response = (new SifInternalApiClient())->viewInvoice($actorId, $roles, $uuidFactura);
    $status = (int) ($response['_http_status'] ?? 0);
    unset($response['_http_status']);
    if ($status < 200 || $status >= 300 || ($response['ok'] ?? null) !== true) {
        throw new RuntimeException('No es pot rellegir el document al SIF', 502);
    }

    $workspace = SifPaymentWorkspace::projectInvoiceView($response);
    $workspace['ok'] = true;
    $workspace['mutation_contract'] = [
        'existing_invoice' => 'registerPayment',
        'invoice_before_payment' => 'registerPayment_only',
        'overpayment' => 'UC-104',
        'reallocation' => 'UC-105',
        'claim' => 'UC-024',
        'tpv' => 'reconcile_first',
        'credit' => 'specific_compensation',
    ];
    http_response_code(200);
    echo json_encode($workspace, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'mutation_performed' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut carregar el detall econòmic SIF'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
