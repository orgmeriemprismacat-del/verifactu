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

if (!isset($configOk)
    || !$configOk
    || !isset($_SESSION['usuari'], $_SESSION['intranet'])
) {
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
        throw new RuntimeException('Invalid authenticated session', 401);
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $usuariObject,
        $intranetObject,
        '/alumnes/mostrar-alumne/'
    );

    $csrfSession = (string) ($_SESSION['csrf_alumnes_lifecycle'] ?? '');
    $csrfHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($csrfSession === ''
        || $csrfHeader === ''
        || !hash_equals($csrfSession, $csrfHeader)
    ) {
        throw new RuntimeException('Invalid CSRF token', 403);
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        throw new RuntimeException('Invalid JSON', 400);
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if (!in_array(
        $action,
        [
            'preview_add',
            'plan_add',
            'preview_remove',
            'plan_remove',
            'execute_remove',
        ],
        true
    )) {
        throw new RuntimeException('Invalid group participant action', 422);
    }

    $uuidFactura = strtolower(trim((string) ($payload['uuid_factura'] ?? '')));
    if (preg_match(
        '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
        $uuidFactura
    ) !== 1) {
        throw new RuntimeException('Invalid group invoice UUID', 422);
    }

    $actorText = $usuariObject->getUsuari();
    $actorId = is_object($actorText) && method_exists($actorText, 'get')
        ? trim((string) $actorText->get())
        : '';
    $roles = $usuariObject->getRols();
    if ($actorId === '' || !is_array($roles) || $roles === []) {
        throw new RuntimeException(
            'Authenticated actor has no usable identity or roles',
            403
        );
    }

    $idInsc = null;
    if (in_array(
        $action,
        ['preview_remove', 'plan_remove', 'execute_remove'],
        true
    )) {
        $idInscRaw = $payload['id_insc'] ?? null;
        if (filter_var(
            $idInscRaw,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        ) === false) {
            throw new RuntimeException(
                'Invalid group participant enrollment',
                422
            );
        }
        $idInsc = (int) $idInscRaw;

        (new LegacyUsocLifecycleGuard())->assertMayUseLegacyMutation(
            $usuariObject,
            $idInsc,
            'cancellation'
        );
    }

    $client = new SifInternalApiClient();

    $groupPayload = $payload;
    $groupPayload['uuid_factura'] = $uuidFactura;
    $groupPayload['action'] = $action === 'execute_remove'
        ? 'plan_remove'
        : $action;

    $groupResponse = $client->manageGroupParticipantChange(
        $actorId,
        $roles,
        $groupPayload
    );
    $groupStatus = (int) ($groupResponse['_http_status'] ?? 200);
    unset($groupResponse['_http_status']);

    if ($groupStatus === 401 || $groupStatus >= 500 || $groupStatus === 0) {
        throw new RuntimeException(
            'SIF group participant service unavailable',
            502
        );
    }
    if ($groupStatus < 200 || $groupStatus >= 300) {
        http_response_code($groupStatus);
        echo json_encode(
            $groupResponse,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    if (!in_array($action, ['plan_remove', 'execute_remove'], true)) {
        http_response_code(200);
        echo json_encode(
            $groupResponse,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    $handoff = $groupResponse['canonical_cancellation'] ?? null;
    if (!is_array($handoff) || ($handoff['ready'] ?? false) !== true) {
        http_response_code(200);
        echo json_encode(
            array_merge(
                $groupResponse,
                [
                    'canonical_prepared' => false,
                    'can_execute_remove' => false,
                ]
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    $canonicalDecision = $handoff['decision'] ?? null;
    if (!is_array($canonicalDecision)) {
        throw new RuntimeException(
            'Group cancellation handoff has no canonical decision',
            409
        );
    }

    $_SESSION['sif_enrollment_cancellation'] ??= [];
    if (!is_array($_SESSION['sif_enrollment_cancellation'])) {
        $_SESSION['sif_enrollment_cancellation'] = [];
    }

    $requestId = trim((string) (
        $_SESSION['sif_enrollment_cancellation'][$idInsc] ?? ''
    ));
    if ($requestId === '') {
        $requestId = 'CANCEL-GROUP-'
            . date('Ymd')
            . '-'
            . bin2hex(random_bytes(12));
        $_SESSION['sif_enrollment_cancellation'][$idInsc] = $requestId;
    }

    $canonicalPreview = $client->manageEnrollmentCancellation(
        $actorId,
        $roles,
        [
            'action' => 'preview',
            'request_id' => $requestId,
            'id_insc' => $idInsc,
            'reason_code' => 'GROUP_PARTICIPANT_REMOVAL',
        ]
    );
    $canonicalStatus = (int) ($canonicalPreview['_http_status'] ?? 200);
    unset($canonicalPreview['_http_status']);

    if ($canonicalStatus < 200 || $canonicalStatus >= 300) {
        throw new RuntimeException(
            'Canonical cancellation preview could not be prepared',
            $canonicalStatus >= 400 && $canonicalStatus <= 599
                ? $canonicalStatus
                : 502
        );
    }

    $groupAvailable = money(
        $groupResponse['preview']['participant']['funds_attributed']
        ?? null
    );
    $canonicalAvailable = money(
        $canonicalPreview['snapshot']['available_funds']
        ?? null
    );
    if ($groupAvailable !== $canonicalAvailable) {
        throw new RuntimeException(
            'Group and canonical cancellation fund snapshots disagree',
            409
        );
    }
    if (($canonicalPreview['snapshot']['fund_attribution_review_required']
        ?? false) === true
    ) {
        http_response_code(200);
        echo json_encode(
            array_merge(
                $groupResponse,
                [
                    'canonical_prepared' => true,
                    'canonical_preview' => $canonicalPreview,
                    'canonical_decision' => $canonicalDecision,
                    'can_execute_remove' => false,
                    'canonical_block_reason' => (string) (
                        $canonicalPreview['snapshot'][
                            'fund_attribution_review_reason'
                        ]
                        ?? 'FUND_ATTRIBUTION_REVIEW_REQUIRED'
                    ),
                ]
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    if ($action === 'plan_remove') {
        http_response_code(200);
        echo json_encode(
            array_merge(
                $groupResponse,
                [
                    'canonical_prepared' => true,
                    'canonical_preview' => $canonicalPreview,
                    'canonical_decision' => $canonicalDecision,
                    'can_execute_remove' =>
                        ($canonicalDecision['economic_action'] ?? '') !== 'PENDING'
                        && ($canonicalDecision['fiscal_action'] ?? '') !== 'PENDING',
                ]
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    if (($canonicalDecision['economic_action'] ?? '') === 'PENDING'
        || ($canonicalDecision['fiscal_action'] ?? '') === 'PENDING'
    ) {
        throw new RuntimeException(
            'Group participant cancellation still requires economic or fiscal review',
            409
        );
    }

    $execute = $client->manageEnrollmentCancellation(
        $actorId,
        $roles,
        [
            'action' => 'execute',
            'request_id' => $requestId,
            'id_insc' => $idInsc,
            'decision' => $canonicalDecision,
        ]
    );
    $executeStatus = (int) ($execute['_http_status'] ?? 200);
    unset($execute['_http_status']);

    if ($executeStatus < 200 || $executeStatus >= 300) {
        throw new RuntimeException(
            'Canonical group participant cancellation failed',
            $executeStatus >= 400 && $executeStatus <= 599
                ? $executeStatus
                : 502
        );
    }

    http_response_code(200);
    echo json_encode(
        array_merge(
            $groupResponse,
            [
                'canonical_prepared' => true,
                'canonical_preview' => $canonicalPreview,
                'canonical_decision' => $canonicalDecision,
                'canonical_execution' => $execute,
                'can_finalize_academic' =>
                    ($execute['can_apply_academic'] ?? false) === true,
            ]
        ),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode(
        [
            'ok' => false,
            'error' => $status >= 500
                ? 'SIF group participant change failed'
                : $exception->getMessage(),
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} finally {
    if (is_object($usuariObject)) {
        $_SESSION['usuari'] = serialize($usuariObject);
    }
    if (is_object($intranetObject)) {
        $_SESSION['intranet'] = serialize($intranetObject);
    }
}

function money(mixed $value): string
{
    $raw = trim(str_replace(',', '.', (string) $value));
    if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
        throw new RuntimeException('Invalid group participant amount', 409);
    }

    return number_format((float) $raw, 2, '.', '');
}
