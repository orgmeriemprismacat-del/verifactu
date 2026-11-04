<?php

declare(strict_types=1);

// Finance staff read-only inspection, NOT a payment, token exchange or
// authorization to release the legacy WEB 404 rules.
$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
if (!chdir($root)) {
    http_response_code(503);
    exit;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Mètode no permès']);
    return;
}

require_once $root . '/LegacyPaymentRecoveryIntranetGate.php';
require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalApiClient.php';
require_once $root . '/LegacyPaymentRecoveryPublicView.php';

$user = null;
$intranet = null;
try {
    LegacyPaymentRecoveryIntranetGate::assertEnabled($_SERVER);
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/pagaments/');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $user, $intranet, '/alumnes/pagaments/'
    );
    IntranetMutationCsrf::assertValid('legacy_recovery', $_SERVER);
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '' || strlen($raw) > 256) {
        throw new InvalidArgumentException('Consulta no vàlida', 422);
    }
    $input = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
    if (!is_array($input)) {
        throw new InvalidArgumentException('Consulta no vàlida', 422);
    }
    $request = LegacyPaymentRecoveryIntranetGate::normalize($input);
    $response = (new SifInternalApiClient())->previewLegacyPaymentRecovery(
        $actorId, $roles, $request['identity_type'], $request['id']
    );
    $status = (int) ($response['_http_status'] ?? 0);
    unset($response['_http_status']);
    if ($status !== 200
        || ($response['status'] ?? null) !== 'REVIEW_REQUIRED'
        || ($response['payment_authorized'] ?? null) !== false
        || ($response['billing_confirmed'] ?? null) !== false
        || ($response['may_create_intent'] ?? null) !== false) {
        throw new RuntimeException('El SIF no ha confirmat una vista prèvia segura', 503);
    }
    http_response_code(200);
    $safe = LegacyPaymentRecoveryPublicView::filter($response);
    echo json_encode($safe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    // Neither the browser nor logs should receive database identifiers.
    $status = $code === 401 || $code === 403 ? 403
        : ($code === 422 ? 422 : 503);
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => match ($status) {
            403 => 'No tens autorització per consultar aquesta operació',
            422 => 'Identificador o dades de consulta no vàlides',
            default => 'No s’ha pogut obtenir la revisió del SIF',
        },
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
