<?php

$root = dirname(__DIR__, 2);
chdir($root);

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

ob_start();
require_once $root . '/inc/comprovarSessio.php';
ob_get_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'], $_SESSION['intranet'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session not authorized']);
    return;
}

require_once $root . '/SifInternalApiClient.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/LegacyUsocLifecycleGuard.php';

$usuariObject = null;
$intranetObject = null;

try {
    $usuariObject = unserialize($_SESSION['usuari']);
    $intranetObject = unserialize($_SESSION['intranet']);
    if (!is_object($usuariObject) || !is_object($intranetObject)) {
        throw new RuntimeException('Invalid authenticated session');
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $usuariObject,
        $intranetObject,
        '/alumnes/mostrar-alumne/'
    );

    $csrfSession = (string) ($_SESSION['csrf_alumnes_lifecycle'] ?? '');
    $csrfHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($csrfSession === '' || $csrfHeader === '' || !hash_equals($csrfSession, $csrfHeader)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
        return;
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if (!in_array($action, ['preview', 'execute', 'status'], true)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Invalid cancellation action']);
        return;
    }

    $idInscRaw = $payload['id_insc'] ?? null;
    if (filter_var(
        $idInscRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    ) === false) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Invalid cancellation enrollment']);
        return;
    }
    $idInsc = (int) $idInscRaw;

    (new LegacyUsocLifecycleGuard())->assertMayUseLegacyMutation(
        $usuariObject,
        $idInsc,
        'cancellation'
    );

    $actorText = $usuariObject->getUsuari();
    $actorId = is_object($actorText) && method_exists($actorText, 'get')
        ? trim((string) $actorText->get())
        : '';
    $roles = $usuariObject->getRols();
    if ($actorId === '' || !is_array($roles) || $roles === []) {
        throw new RuntimeException('Authenticated actor has no usable identity or roles');
    }

    $_SESSION['sif_enrollment_cancellation'] ??= [];
    if (!is_array($_SESSION['sif_enrollment_cancellation'])) {
        $_SESSION['sif_enrollment_cancellation'] = [];
    }

    $requestId = trim((string) (
        $_SESSION['sif_enrollment_cancellation'][$idInsc] ?? ''
    ));
    if ($requestId === '') {
        $requestId = 'CANCEL-' . date('Ymd') . '-' . bin2hex(random_bytes(12));
        $_SESSION['sif_enrollment_cancellation'][$idInsc] = $requestId;
    }

    $sifPayload = [
        'action' => $action,
        'request_id' => $requestId,
        'id_insc' => $idInsc,
    ];

    if ($action === 'preview') {
        $sifPayload['reason_code'] = 'ADMIN_CANCELLATION';
    } elseif ($action === 'execute') {
        $decision = $payload['decision'] ?? null;
        if (!is_array($decision)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Cancellation decision is required']);
            return;
        }
        $sifPayload['decision'] = $decision;
    }

    $response = (new SifInternalApiClient())->manageEnrollmentCancellation(
        $actorId,
        $roles,
        $sifPayload
    );

    $status = (int) ($response['_http_status'] ?? 200);
    unset($response['_http_status']);

    if ($status === 401 || $status >= 500 || $status === 0) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'error' => 'SIF cancellation service unavailable',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if (($response['state'] ?? '') === 'COMPLETED') {
        unset($_SESSION['sif_enrollment_cancellation'][$idInsc]);
    }

    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode(
        $response,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'SIF enrollment cancellation failed'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (is_object($usuariObject)) {
        $_SESSION['usuari'] = serialize($usuariObject);
    }
    if (is_object($intranetObject)) {
        $_SESSION['intranet'] = serialize($intranetObject);
    }
}
