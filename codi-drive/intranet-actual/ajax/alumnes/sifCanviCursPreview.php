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

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Session not authorized']);
    return;
}

require_once $root . '/SifInternalApiClient.php';
require_once $root . '/ConnexioWeb.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/LegacyUsocLifecycleGuard.php';

$usuariObject = null;

try {
    $usuariObject = unserialize($_SESSION['usuari']);
    if (!is_object($usuariObject)) {
        throw new RuntimeException('Invalid authenticated session');
    }

    $actorText = $usuariObject->getUsuari();
    $actorId = is_object($actorText) && method_exists($actorText, 'get')
        ? trim((string) $actorText->get())
        : '';
    $roles = $usuariObject->getRols();
    if (!is_array($roles)) {
        $roles = [];
    }

    if ($actorId === '' || $roles === []) {
        throw new RuntimeException('Authenticated actor has no usable identity or roles');
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();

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

    $sourceEnrollmentId = $payload['source_enrollment_id'] ?? null;
    if (
        filter_var(
            $sourceEnrollmentId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        ) === false
    ) {
        throw new RuntimeException('Invalid source enrollment id', 422);
    }

    (new LegacyUsocLifecycleGuard())->assertMayUseLegacyMutation(
        $usuariObject,
        (int) $sourceEnrollmentId,
        'course_change'
    );

    // UC-026/071: browser values are not the authority for source money,
    // holder identity or discount state. Re-read them for the preview fingerprint.
    $conWeb = new ConnexioWeb();
    $conWeb->connectarBD();
    try {
        $stmt = $conWeb->prepare(
            "SELECT CURS, A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC,
                    DNI, NOM, COGNOMS
             FROM inscripcions WHERE ID = ? LIMIT 1"
        );
        $sourceId = (int) $sourceEnrollmentId;
        $stmt->bind_param("i", $sourceId);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows() !== 1) {
            $conWeb->closeStmt();
            throw new RuntimeException('Source enrollment not found or ambiguous', 409);
        }
        $stmt->bind_result(
            $sourceCourse,
            $sourceAmount,
            $sourcePaid,
            $discountType,
            $discountStatus,
            $holderNif,
            $holderName,
            $holderSurnames
        );
        $stmt->fetch();
        $conWeb->closeStmt();
    } finally {
        $conWeb->desconectarBD();
    }

    $payload['source_course'] = (string) $sourceCourse;
    $payload['original_amount'] = number_format((float) $sourceAmount, 2, '.', '');
    $payload['paid_amount'] = number_format((float) $sourcePaid, 2, '.', '');
    $payload['holder_nif_cif'] = trim((string) $holderNif);
    $payload['holder_name'] = trim(
        trim((string) $holderName)
        . ' '
        . trim((string) $holderSurnames)
    );
    $payload['discounts'] = [[
        'scope' => 'SOURCE',
        'type' => (string) $discountType,
        'status' => (string) $discountStatus,
        'label' => 'Descompte heretat del registre origen',
    ]];

    $client = new SifInternalApiClient();
    $response = $client->previewCourseChange($actorId, $roles, $payload);

    $status = (int) ($response['_http_status'] ?? 200);
    unset($response['_http_status']);

    if ($status === 401 || $status >= 500 || $status === 0) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'error' => 'SIF internal service unavailable',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'SIF course change preview failed'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (is_object($usuariObject)) {
        $_SESSION['usuari'] = serialize($usuariObject);
    }
}
