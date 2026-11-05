<?php

declare(strict_types=1);

// Staged intranet adapter; publish only with the complete authenticated
// payments workspace and CSRF token producer (not the legacy GET mutators).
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
    if (!is_array($input)) {
        throw new InvalidArgumentException('JSON del rebut no vàlid', 422);
    }

    // Never forward a browser's invented allocations, signatures, actor,
    // receipt source or fund ownership overrides to the signed SIF API.
    $allowed = [
        'source_type', 'uuid_operation', 'idpag', 'external_receipt_type',
        'external_receipt_id', 'amount', 'movement_date', 'invoice_uuids',
        'recorded_payer',
    ];
    if (array_diff(array_keys($input), $allowed) !== []) {
        throw new InvalidArgumentException('Camps no autoritzats al rebut compartit', 422);
    }
    $payer = $input['recorded_payer'] ?? null;
    if (!is_array($payer) || array_diff(array_keys($payer), ['type', 'ref']) !== []) {
        throw new InvalidArgumentException('Falta el pagador consignat de la transferència', 422);
    }
    // The operator captures the person/entity actually indicated by the
    // transfer/manual receipt, not the invoice's tax recipient. The SIF stores
    // this as an immutable operator declaration, not bank certification.
    $result = (new SifInternalApiClient())->registerOrderedSharedReceipt(
        $actorId, $roles, $input
    );
    $status = (int) ($result['_http_status'] ?? 0);
    unset($result['_http_status']);
    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode(
        $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'mutation_performed' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut registrar el rebut compartit al SIF'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
