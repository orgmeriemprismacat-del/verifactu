<?php

declare(strict_types=1);

$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
chdir($root);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'status' => 'METHOD_NOT_ALLOWED']);
    return;
}

require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifRectificationAccess.php';
require_once $root . '/SifInternalApiClient.php';
require_once $root . '/Uc049InvoiceMailPreview.php';

$user = null;
$intranet = null;
try {
    [$user, $intranet] = LegacyInvoiceReadContext::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $actor = SifRectificationAccess::resolve($user, $intranet);
    SifRectificationAccess::assertCsrf($_SERVER);
    $scope = defined('UC049_MAIL_SCOPE') ? UC049_MAIL_SCOPE : 'DEV_QA_REDIRECT_ONLY';
    $fiscal = $scope === 'CONFIRMED_FISCAL_CONTACT';
    $environment = strtolower(trim((string) getenv('SIF_ENV')));
    if (!in_array($scope, ['DEV_QA_REDIRECT_ONLY', 'CONFIRMED_FISCAL_CONTACT'], true)
        || (!$fiscal && $environment !== 'development')
        || !in_array($environment, ['development', 'test', 'preproduction', 'production'], true)) {
        throw new RuntimeException('UC049 QA preview is DEV only', 503);
    }
    if (preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD',
        trim((string) ($_SERVER['CONTENT_TYPE'] ?? ''))) !== 1) {
        throw new RuntimeException('UC049 JSON media type required', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) {
        throw new RuntimeException('UC049 request too large', 413);
    }
    try {
        $payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new RuntimeException('UC049 malformed JSON', 422);
    }
    if (!is_array($payload) || array_is_list($payload)) {
        throw new RuntimeException('UC049 preview object required', 422);
    }
    $documentId = Uc049InvoiceMailPreview::documentId($payload);
    $client = new SifInternalApiClient();
    $response = $fiscal
        ? $client->previewUc049FiscalInvoiceMail($actor['actor_id'], $actor['roles'], $documentId)
        : $client->previewUc049InvoiceMail($actor['actor_id'], $actor['roles'], $documentId);
    $http = $response['_http_status'] ?? null;
    if ($http !== 200) {
        throw new RuntimeException('UC049 preview unavailable',
            in_array($http, [403, 404, 409, 422, 503], true) ? $http : 502);
    }
    echo json_encode(Uc049InvoiceMailPreview::forBrowser($response, $scope),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $http = (int) $error->getCode();
    http_response_code(in_array($http, [401, 403, 404, 409, 413, 415, 422, 503], true) ? $http : 502);
    echo json_encode(['ok' => false, 'status' => 'UC049_QA_PREVIEW_UNAVAILABLE']);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
