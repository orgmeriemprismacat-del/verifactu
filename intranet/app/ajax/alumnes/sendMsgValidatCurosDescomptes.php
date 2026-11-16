<?php

declare(strict_types=1);

// Canonical USOC-only secretary endpoint. Legacy Intranet.php is empty in this
// release; no calls to legacy writers, SMTP or a generic discount mutator.
// Default: 503. PRE/PROD remain blocked; DEV requires explicit safe cutover.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 3) . '/app/UC019SecretaryAccess.php';
require_once dirname(__DIR__, 3) . '/app/DiscountValidationNotificationStatus.php';

$usocDiagnosticPhase = 'FEATURE_GATE';
$usocDiagnosticAction = null;
$usocDiagnosticUpstreamError = null;
$usocDiagnosticUpstreamHttp = null;
try {
    UC019SecretaryAccess::assertEnabled();
    $usocDiagnosticPhase = 'HTTP_METHOD';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Metode no permes', 405);
    }

    $usocDiagnosticPhase = 'SESSION_RECHECK';
    require dirname(__DIR__, 3) . '/app/inc/comprovarSessio.php';
    $usocDiagnosticPhase = 'ACTION';
    $action = $_POST['action'] ?? null;
    $usocDiagnosticAction = $action;
    if (!is_string($action) || !in_array($action, [
        'list', 'preview', 'decide', 'payment-access'
    ], true)) {
        throw new RuntimeException('Accio de secretaria no admesa', 422);
    }
    $usocDiagnosticPhase = 'SECTION_ACL';
    [$actorId, $roles] = UC019SecretaryAccess::actor(
        (bool) ($configOk ?? false),
        in_array($action, ['list', 'preview'], true) ? 'READ' : 'WRITE'
    );

    $usocDiagnosticPhase = 'CSRF';
    $expectedCsrf = $_SESSION['csrf_validar_descomptes'] ?? null;
    $csrf = $_POST['csrfToken'] ?? null;
    if (!is_string($expectedCsrf) || !is_string($csrf)
        || strlen($expectedCsrf) !== 64
        || preg_match('/^[a-f0-9]{64}$/D', $expectedCsrf) !== 1
        || !hash_equals($expectedCsrf, $csrf)) {
        throw new RuntimeException('Token de sessio no valid', 403);
    }

    $usocDiagnosticPhase = 'SIF_CLIENT';
    require_once dirname(__DIR__, 3) . '/app/SifInternalUsocClient.php';
    $client = new SifInternalUsocClient();
    $usocDiagnosticPhase = 'SIF_REQUEST';
    if ($action === 'list') {
        $rawAfter = $_POST['afterId'] ?? '0';
        $afterId = $rawAfter === '0' ? 0 : UC019SecretaryAccess::enrollmentId($rawAfter);
        $result = $client->secretaryValidationList($actorId, $roles, $afterId);
        if (!is_array($result['queue']['entries'] ?? null)
            || !is_bool($result['queue']['has_more'] ?? null)
            || !is_int($result['queue']['next_after_id'] ?? null)) {
            throw new RuntimeException('Resposta de cua USOC incompleta', 503);
        }
        $data = ['ok' => true, 'status' => 'FOUND', 'queue' => $result['queue']];
    } elseif ($action === 'preview') {
        $idInsc = UC019SecretaryAccess::enrollmentId($_POST['idInsc'] ?? null);
        $result = $client->secretaryValidationPreview($actorId, $roles, $idInsc);
        $entry = $result['enrollment'] ?? null;
        if (!is_array($entry)) {
            throw new RuntimeException('Resposta de consulta USOC incompleta', 503);
        }
        $data = ['ok' => true, 'status' => 'FOUND', 'enrollment' => $entry];
    } elseif ($action === 'payment-access') {
        $idInsc = UC019SecretaryAccess::enrollmentId($_POST['idInsc'] ?? null);
        $result = $client->secretaryPaymentAccess($actorId, $roles, $idInsc);
        $access = $result['access'] ?? null;
        if (!is_array($access) || ($access['id_insc'] ?? null) !== $idInsc
            || ($access['purpose'] ?? null) !== 'ENROLLMENT_ACCESS_ONLY'
            || ($access['payment_created'] ?? true) !== false
            || ($access['notification_sent'] ?? true) !== false
            || !is_string($access['url'] ?? null)
            || preg_match('#^https://pay-dev\.prisma\.cat/pagament/usoc2\.[A-Za-z0-9_-]+$#D', $access['url']) !== 1) {
            throw new RuntimeException('Resposta d acces USOC incompleta', 503);
        }
        $data = ['ok' => true, 'status' => 'ACCESS_CREATED', 'access' => $access];
    } elseif ($action === 'decide') {
        $idInsc = UC019SecretaryAccess::enrollmentId($_POST['idInsc'] ?? null);
        $requested = UC019SecretaryAccess::decision($_POST['verificat'] ?? null);
        $requestId = UC019SecretaryAccess::requestId($_POST['requestId'] ?? null);
        $result = $client->secretaryValidationApply(
            $actorId, $roles, $requestId, $idInsc, $requested
        );
        $usocDiagnosticPhase = 'SIF_RESPONSE';
        // Preserve an explicit rejection instead of mislabeling it as a missing
        // decision payload. The request ID remains unchanged for reconciliation.
        $upstreamStatus = (int) ($result['_http_status'] ?? 0);
        if (($result['ok'] ?? false) !== true || $upstreamStatus < 200 || $upstreamStatus >= 300) {
            // Preserve the real PAY status for private diagnostics: an HTTP 500
            // is mapped to 503 for the browser but must not be labelled PAY 503.
            // Only literal allowlisted errors are classified; raw text is never logged.
            $usocDiagnosticUpstreamHttp = $upstreamStatus;
            $usocDiagnosticUpstreamError = $upstreamStatus >= 500 && $upstreamStatus <= 599
                ? ($result['error'] ?? null) : null;
            $code = in_array($upstreamStatus, [401,403,409,422,503], true) ? $upstreamStatus : 503;
            throw new RuntimeException('UC019_UPSTREAM_HTTP_'.$code, $code);
        }
        $usocDiagnosticPhase = 'RESULT_VALIDATION';
        $entry = $result['decision'] ?? null;
        if (!is_array($entry) || ($entry['state'] ?? null) !== 'COMMITTED'
            || ($entry['request_id'] ?? null) !== $requestId
            || (int) ($entry['id_insc'] ?? 0) !== $idInsc
            || (int) ($entry['valid_desc'] ?? 0) !== $requested
            || ($entry['notification_sent'] ?? true) !== false) {
            throw new RuntimeException('USOC requereix reconciliacio de la decisio', 409);
        }
        $replay = ($entry['idempotency_reused'] ?? false) === true;
        // Optional presentation data must never invalidate COMMITTED or cause
        // a new decision when an older SIF omits a delivery state.
        $deliveries = DiscountValidationNotificationStatus::fromReported($entry['notification_deliveries'] ?? null);
        $data = [
            'ok' => true,
            'status' => $replay ? 'ALREADY_APPLIED' : 'APPLIED',
            'message' => $requested === 1
                ? 'Afiliacio validada al WEB i SIF. Avis de pagament pendent de tramitacio.'
                : 'Afiliacio denegada al WEB i SIF. Comunicacio pendent de tramitacio.',
            'requestId' => $requestId,
            'idInsc' => $idInsc,
            'validDesc' => $requested,
            'denialOffer' => $entry['denial_offer'] ?? null,
            'notificationSent' => false,
            'notificationStatus' => DiscountValidationNotificationStatus::aggregate($deliveries),
            'notification_deliveries' => $deliveries,
            'paymentLinkCreated' => false,
        ];
    } else {
        throw new RuntimeException('Accio de secretaria no admesa', 422);
    }

    $httpStatus = (int) ($result['_http_status'] ?? 0);
    if ($httpStatus < 200 || $httpStatus >= 300 || ($result['ok'] ?? false) !== true) {
        throw new RuntimeException('El SIF no ha confirmat la decisio', 409);
    }
    http_response_code(200);
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (\Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 405, 409, 422, 503], true)
        ? $code : 503;
    http_response_code($status);
    require_once dirname(__DIR__, 3) . '/app/IntranetUsocValidationFailureDiagnostic.php';
    IntranetUsocValidationFailureDiagnostic::report(
        $usocDiagnosticAction, $usocDiagnosticPhase, $error, $status,
        $usocDiagnosticUpstreamError, $usocDiagnosticUpstreamHttp
    );
    echo json_encode([
        'ok' => false,
        'status' => $status === 409 ? 'REVIEW_REQUIRED' : 'UNAVAILABLE',
        'httpStatus' => $status,
        'message' => $status === 409
            ? 'La decisio no es pot confirmar; conserva el mateix requestId i revisa el SIF.'
            : 'Operacio de secretaria no disponible o no autoritzada.',
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}

