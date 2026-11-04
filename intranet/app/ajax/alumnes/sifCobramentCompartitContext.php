<?php

declare(strict_types=1);

// Read-only preview of existing PACK/GRUP invoices, forwarded through signed SIF API.
// This is a staged intranet file, not a complete legacy intranet release.
$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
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
require_once $root . '/IntranetMutationCsrf.php';

$user = null;
$intranet = null;
try {
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/pagaments/');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $user, $intranet, '/alumnes/pagaments/'
    );
    IntranetMutationCsrf::assertValid('shared_receipt', $_SERVER);
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

    $raw = file_get_contents('php://input');
    $input = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($input) || array_keys($input) !== ['uuid_factura']
        || !is_string($input['uuid_factura'])) {
        throw new InvalidArgumentException('Indica una factura SIF existent', 422);
    }

    $response = (new SifInternalApiClient())->previewOrderedSharedReceipt(
        $actorId, $roles, $input['uuid_factura']
    );
    $status = (int) ($response['_http_status'] ?? 0);
    unset($response['_http_status']);
    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode(
        $response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if ($status < 400 || $status > 599) {
        $status = 500;
    }
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut consultar l’abast de la factura al SIF'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
