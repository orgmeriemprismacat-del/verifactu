<?php

declare(strict_types=1);

// UC-002 opt-in receipt notice. Deliberately separate from cobrar/PaymentService.
// Permanent 503 for unapproved channel cutover; no flag bypass. No mail or money.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode([
    'ok' => false,
    'status' => 'UNAVAILABLE',
    'notice_queued' => false,
    'message' => 'Confirmació manual de rebut no disponible fins a la validació del canal.',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;

$root = dirname(__DIR__, 2);
chdir($root);

require_once $root . '/Uc002PaymentAccess.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifInternalApiClient.php';
require_once $root . '/SifPaymentWorkspace.php';

try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        throw new RuntimeException('Cal POST per preparar la confirmació', 405);
    }
    [$actorId, $roles] = Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE, $_SERVER);
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    $payload = Uc002PaymentAccess::readJson(
        is_string($raw) ? $raw : '',
        (string) ($_SERVER['CONTENT_TYPE'] ?? '')
    );

    $keys = array_keys($payload);
    sort($keys, SORT_STRING);
    if ($keys !== ['uuid_factura', 'uuid_payment']) {
        throw new InvalidArgumentException('Només es poden indicar rebut i factura', 422);
    }
    $uuidPattern = '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di';
    $paymentId = $payload['uuid_payment'] ?? null;
    $invoiceId = $payload['uuid_factura'] ?? null;
    if (!is_string($paymentId) || !is_string($invoiceId)
        || preg_match($uuidPattern, $paymentId) !== 1
        || preg_match($uuidPattern, $invoiceId) !== 1) {
        throw new InvalidArgumentException('Identificació de rebut/factura no vàlida', 422);
    }
    $paymentId = strtolower($paymentId);
    $invoiceId = strtolower($invoiceId);

    $client = new SifInternalApiClient();
    $view = $client->viewInvoice($actorId, $roles, $invoiceId);
    $http = $view['_http_status'] ?? null;
    unset($view['_http_status']);
    if (!is_int($http) || $http < 200 || $http >= 300
        || ($view['ok'] ?? null) !== true
        || ($view['invoice']['uuid_factura'] ?? null) !== $invoiceId) {
        throw new RuntimeException('No es pot rellegir la factura SIF', 502);
    }
    $workspace = SifPaymentWorkspace::projectInvoiceView($view);
    if (($workspace['read_integrity'] ?? false) !== true) {
        throw new RuntimeException('Situació econòmica incompleta; revisió necessària', 409);
    }
    $found = 0;
    foreach ($workspace['payments'] as $payment) {
        if (!is_array($payment) || ($payment['UUID_PAYMENT'] ?? null) !== $paymentId) {
            continue;
        }
        if (($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($payment['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || !in_array($payment['METODE'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || !in_array($payment['TIPUS_ASSIGNACIO'] ?? null, ['INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT'], true)) {
            throw new RuntimeException('El rebut correspon a un altre circuit', 409);
        }
        ++$found;
    }
    if ($found !== 1) {
        throw new RuntimeException('Rebut de la factura absent o ambigua', 409);
    }

    // The second signed request never carries an amount, email or payment key.
    // A timeout can leave an outbox row; it must NEVER trigger a new charge.
    try {
        $notice = $client->queueManualReceiptNotice($actorId, $roles, $paymentId);
    } catch (Throwable) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'notice_queued' => null,
            'notice_recovery_required' => true,
            'uuid_payment' => $paymentId,
            'error' => 'Resultat de la notificació desconegut; no repetiu el cobrament.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }
    $noticeHttp = $notice['_http_status'] ?? null;
    unset($notice['_http_status']);
    if (!is_int($noticeHttp) || $noticeHttp < 200 || $noticeHttp >= 300
        || ($notice['ok'] ?? null) !== true
        || ($notice['notification_queued'] ?? null) !== true
        || ($notice['mail_sent'] ?? null) !== false
        || ($notice['uuid_payment'] ?? null) !== $paymentId
        || !is_string($notice['uuid_notification'] ?? null)
        || preg_match($uuidPattern, $notice['uuid_notification']) !== 1) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'notice_queued' => null,
            'notice_recovery_required' => true,
            'uuid_payment' => $paymentId,
            'error' => 'Resposta de cua no acreditada; el cobrament continua sent vàlid.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'notice_queued' => true,
        'mail_sent' => false,
        'uuid_payment' => $paymentId,
        'uuid_notification' => $notice['uuid_notification'],
        'status' => $notice['notice_status'] ?? null,
        'idempotency_reused' => $notice['idempotency_reused'] ?? null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $code = $error->getCode();
    $status = in_array($code, [400, 401, 403, 405, 409, 413, 415, 422, 502, 503], true) ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'notice_queued' => false,
        'error' => $status >= 500
            ? 'No es pot preparar la notificació al SIF'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
