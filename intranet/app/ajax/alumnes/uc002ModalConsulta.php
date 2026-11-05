<?php

declare(strict_types=1);

// UC-002 economic read for legacy student consultation. This independent
// endpoint remains CLOSED until role/CSRF/HMAC/MySQL/session/browser E2E.
// No URL flag or GET may bypass this unconditional release barrier.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode([
    'ok' => false,
    'status' => 'UNAVAILABLE',
    'mutation_performed' => false,
    'message' => 'La consulta econòmica SIF del modal està pendent de validació.',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;

// Prepared post-cutover handler; unreachable while 503 barrier is present.
$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
chdir($root);
require_once $root . '/Uc002PaymentAccess.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifInternalApiClient.php';
require_once $root . '/SifPaymentWorkspace.php';
require_once $root . '/Uc002LegacyPaymentModalReadModel.php';

try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        throw new RuntimeException('La consulta econòmica requereix POST', 405);
    }
    [$actorId, $roles] = Uc002PaymentAccess::open(false);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid('uc002_legacy_modal', $_SERVER);
    $body = file_get_contents('php://input', false, null, 0, 16385);
    $input = Uc002PaymentAccess::readJson(
        is_string($body) ? $body : '',
        (string) ($_SERVER['CONTENT_TYPE'] ?? '')
    );
    if (array_keys($input) !== ['id_insc']) {
        throw new InvalidArgumentException('Només es pot consultar una matrícula', 422);
    }

    $client = new SifInternalApiClient();
    $read = new Uc002LegacyPaymentModalReadModel(
        fn (array $criteria): array => $client->searchInvoices($actorId, $roles, $criteria, 50),
        fn (string $uuid): array => $client->viewInvoice($actorId, $roles, $uuid)
    );
    $result = $read->forEnrollment($input['id_insc']);
    http_response_code(200);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [400, 401, 403, 405, 409, 413, 415, 422, 502, 503], true) ? $code : 502;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'mutation_performed' => false,
        'error' => $status >= 500
            ? 'No es pot completar la consulta econòmica SIF'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
