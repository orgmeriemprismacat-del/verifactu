<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Mètode no admès', 405);
    }
    require_once $root . '/Uc076SubsanationConfig.php';
    $config = Uc076SubsanationConfig::load();
    Uc076SubsanationConfig::assertReady($config);
    foreach (['LegacyInvoiceReadContext', 'LegacyInvoiceReadAuthorization', 'LegacyInvoiceMutationAuthorization',
        'SifAuthenticatedActor', 'IntranetMutationCsrf', 'SifInternalApiClient', 'Uc076SubsanationAccess',
        'Uc076SubsanationWorkflow', 'Uc076SubsanationSessionTransport', 'Uc076InvoiceSelection'] as $class) {
        if (!is_file($root . '/' . $class . '.php')) throw new RuntimeException('Dependència UC-076 absent', 503);
        require_once $root . '/' . $class . '.php';
    }
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/factura/');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $actor = Uc076SubsanationAccess::resolve($user, $intranet, $config);
    IntranetMutationCsrf::assertValid('uc076_subsanation', $_SERVER);
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json') {
        throw new RuntimeException('Cal enviar JSON', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if (!is_string($raw) || strlen($raw) > 65536) throw new RuntimeException('Petició massa gran', 413);
    try { $request = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new RuntimeException('JSON invàlid', 422); }
    if (!is_array($request) || array_is_list($request)) throw new RuntimeException('Cal un objecte JSON', 422);
    // Persist refreshed legacy identity before releasing the session to the transport.
    LegacyInvoiceReadContext::persist($user, $intranet);
    $workflow = new Uc076SubsanationWorkflow($_SESSION, $config);
    $send = static fn (string $id, array $roles, array $payload): array =>
        Uc076SubsanationSessionTransport::send($workflow, $id, $roles, $payload,
            static fn (string $id, array $roles, array $payload): array =>
                (new SifInternalApiClient())->manageFiscalRecordCorrection($id, $roles, $payload));
    $response = $workflow->handle($request, $actor, $send);
    http_response_code($response['ok'] ? 200 : 409);
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 405, 409, 413, 415, 422, 503], true) ? $code : 503;
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $status >= 500 ? 'El circuit de subsanació no està disponible.' : $error->getMessage()], JSON_UNESCAPED_UNICODE);
}
