<?php

declare(strict_types=1);

$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Mètode no permès']);
    return;
}
require_once $root . '/Uc075CancellationConfig.php';
$user = $intranet = null;
$persistAllowed = true;
try {
    $config = Uc075CancellationConfig::load();
    Uc075CancellationConfig::assertReady($config); // OFF before session or client.
    foreach (['LegacyInvoiceReadContext', 'LegacyInvoiceReadAuthorization',
        'LegacyInvoiceMutationAuthorization', 'SifAuthenticatedActor', 'IntranetMutationCsrf',
        'SifInternalApiClient', 'Uc075CancellationAccess', 'Uc075CancellationWorkflow'] as $class) {
        $file = $root . '/' . $class . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('Dependència del circuit fiscal no disponible', 503);
        }
        require_once $file;
    }
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/factura/');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $actor = Uc075CancellationAccess::resolve($user, $intranet, $config);
    IntranetMutationCsrf::assertValid('uc075_cancellation', $_SERVER);
    if (!str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
        throw new RuntimeException('Cal enviar application/json', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($raw) || strlen($raw) > 16384) {
        throw new RuntimeException('Petició massa gran', 413);
    }
    try {
        $request = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('JSON invàlid', 400, $error);
    }
    if (!is_array($request) || array_is_list($request)) {
        throw new RuntimeException('Cal un objecte JSON', 422);
    }
    // Construct the shared client only for the actions that contact SIF.
    $workflow = new Uc075CancellationWorkflow($_SESSION, $config);
    $send = static function (string $actorId, array $roles, array $payload) use (&$persistAllowed, $workflow): array {
        if (($payload['action'] ?? null) === 'view_invoice') {
            return (new SifInternalApiClient())->viewInvoice($actorId, $roles, $payload['uuid_factura']);
        }
        if (($payload['action'] ?? null) === 'search_invoice') {
            return (new SifInternalApiClient())->searchInvoices($actorId, $roles, ['num_visible' => $payload['num_visible']], 2);
        }
        if (($payload['action'] ?? null) === 'get_record') {
            // Read-only recovery can run before an imported workspace exists.
            // Keep the session lock while installing its authoritative review.
            return (new SifInternalApiClient())->manageFiscalRecordCorrection($actorId, $roles, $payload);
        }
        // Save the UNKNOWN state before HTTP, including a process interruption.
        // Another request may only replay these exact stored business IDs.
        $sessionUser = $_SESSION['usuari'] ?? null;
        $operationId = $_SESSION['_uc075_cancellation']['operation_id'] ?? null;
        if (!session_write_close()) {
            throw new RuntimeException('No es pot conservar l’estat de recuperació', 503);
        }
        try {
            return (new SifInternalApiClient())->manageFiscalRecordCorrection($actorId, $roles, $payload);
        } finally {
            if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
                $persistAllowed = false;
                throw new RuntimeException('No es pot recuperar la sessió de l’operació', 503);
            }
            if (($_SESSION['usuari'] ?? null) !== $sessionUser
                || ($_SESSION['_uc075_cancellation']['operation_id'] ?? null) !== $operationId
                || ($_SESSION['_uc075_cancellation']['actor_id'] ?? null) !== $actorId) {
                $persistAllowed = false;
                throw new RuntimeException('La sessió ha canviat durant l’operació', 401);
            }
            $workflow->rebindSession($_SESSION);
        }
    };
    LegacyInvoiceReadContext::persist($user, $intranet);
    $response = $workflow->handle($request, $actor, $send);
    if (!$persistAllowed) {
        throw new RuntimeException('La sessió ha canviat; torna a identificar-te', 401);
    }
    http_response_code(($response['ok'] ?? false) ? 200 : 409);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status = in_array((int) $error->getCode(), [400, 401, 403, 405, 409, 413, 415, 422, 503], true)
        ? (int) $error->getCode() : 500;
    http_response_code($status);
    echo json_encode(['ok' => false,
        'error' => $status >= 500 ? 'Circuit d’anul·lació fiscal no disponible' : $error->getMessage()],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if ($persistAllowed && class_exists('LegacyInvoiceReadContext', false)) {
        LegacyInvoiceReadContext::persist($user, $intranet);
    }
}
