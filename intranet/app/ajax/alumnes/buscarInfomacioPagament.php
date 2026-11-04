<?php
declare(strict_types=1);

// UC-002 prepared adapter. Preserve unconditional cutover boundary, no flag bypass.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok' => false, 'status' => 'UNAVAILABLE', 'mutation_performed' => false,
    'message' => 'Consulta de pagaments pendent de validació del canal.']);
return;

$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
require_once $root . '/Uc002PaymentAccess.php';
require_once $root . '/Uc002PaymentSearch.php';
require_once $root . '/Uc002PaymentWebLookup.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifInternalApiClient.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('Mètode no permès', 405);
    [$actorId, $roles] = Uc002PaymentAccess::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE, $_SERVER);
    $input = Uc002PaymentAccess::readJson((string) file_get_contents('php://input', false, null, 0, 16385), (string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $client = new SifInternalApiClient();
    $web = new Uc002PaymentWebLookup();
    $service = new Uc002PaymentSearch(
        fn (array $criteria): array => $client->searchInvoices($actorId, $roles, $criteria, 100),
        $web->enrollments(...), $web->gift(...)
    );
    $result = $service->run($input);
    http_response_code(200);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [400, 401, 403, 405, 409, 413, 415, 422, 502, 503], true) ? $code : 500;
    http_response_code($status);
    echo json_encode(['ok' => false, 'mutation_performed' => false,
        'error' => $status >= 500 ? 'No es pot completar la consulta SIF/WEB' : $error->getMessage()], JSON_UNESCAPED_UNICODE);
}
