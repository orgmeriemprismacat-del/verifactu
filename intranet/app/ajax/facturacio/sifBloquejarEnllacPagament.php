<?php

declare(strict_types=1);

/**
 * Opt-in Intranet AJAX controller. No public web/PAY access and no HTML form.
 * The existing Intranet bootstrap owns the authenticated session.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}
if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
    || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)
) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Payment link administration is disabled']);
    return;
}

$root = dirname((dirname(__DIR__, 3) . '/ajax/facturacio'), 2);
chdir($root);
$sessionUser = null;
$sessionIntranet = null;

try {
    // Existing Intranet controls, shared with SIF course-change preview.
    ob_start();
    try {
        require_once $root . '/inc/comprovarSessio.php';
    } finally {
        ob_end_clean();
    }
    if (!isset($configOk) || !$configOk
        || !isset($_SESSION['usuari'], $_SESSION['intranet'])
    ) {
        throw new RuntimeException('Session not authorized', 401);
    }

    // Load the classes before the established serialized-session format.
    require_once $root . '/Usuari.php';
    require_once $root . '/Intranet.php';
    require_once $root . '/LegacyInvoiceMutationAuthorization.php';
    require_once $root . '/SifPaymentLinkAdminService.php';

    $sessionUser = is_object($_SESSION['usuari'])
        ? $_SESSION['usuari'] : unserialize((string) $_SESSION['usuari']);
    $sessionIntranet = is_object($_SESSION['intranet'])
        ? $_SESSION['intranet'] : unserialize((string) $_SESSION['intranet']);
    if (!is_object($sessionUser) || !is_object($sessionIntranet)) {
        throw new RuntimeException('Invalid authenticated Intranet session', 401);
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $sessionUser, $sessionIntranet, '/alumnes/factura/'
    );

    $csrfSession = (string) ($_SESSION['csrf_sif_link_admin'] ?? '');
    $csrfHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($csrfSession === '' || $csrfHeader === ''
        || !hash_equals($csrfSession, $csrfHeader)
    ) {
        throw new RuntimeException('Invalid Intranet CSRF token', 403);
    }

    $raw = file_get_contents('php://input');
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw new RuntimeException('Invalid JSON request size', 422);
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('Invalid JSON request', 422);
    }
    $action = $data['action'] ?? null;
    $id = $data['id_insc'] ?? null;
    if (!is_int($id) || $id < 1) {
        throw new RuntimeException('Invalid original course enrollment ID', 422);
    }

    $admin = new SifPaymentLinkAdminService();
    if ($action === 'read_original_economics') {
        // This read does not authorize a new CHARGE or infer a debt from WEB.
        $result = $admin->viewOriginalCourseEconomics($sessionUser, $id);
        $pendingReview = (array) ($result['pending_review'] ?? []);
        $hasReviewItems = false;
        foreach ($pendingReview as $items) {
            if (is_array($items) && $items !== []) {
                $hasReviewItems = true;
                break;
            }
        }
        echo json_encode([
            'ok' => true,
            'read_only' => true,
            'anchor_enrollment_id' => $id,
            'requires_fiscal_balance_review' => true,
            'pending_review' => $hasReviewItems,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return;
    }
    if (in_array($action, ['preview_withdrawn_debt', 'prepare_withdrawn_debt'], true)) {
        if (getenv('SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED') !== '1') {
            throw new RuntimeException('Preparació del deute de baixes desactivada', 503);
        }
        $prepare = $action === 'prepare_withdrawn_debt';
        if ($prepare && ($data['confirmed'] ?? null) !== true) {
            throw new RuntimeException('Cal confirmar la preparació de l’expedient', 422);
        }
        $fingerprint = $prepare ? ($data['expected_fingerprint'] ?? null) : null;
        if ($prepare && (!is_string($fingerprint)
            || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1)
        ) {
            throw new RuntimeException('Empremta fiscal invàlida', 422);
        }
        $result = $admin->manageWithdrawnCourseDebt(
            $sessionUser, $id, $prepare ? 'prepare' : 'preview',
            $prepare ? $fingerprint : null
        );
        if (!$prepare) {
            echo json_encode([
                'ok' => true, 'read_only' => true,
                'id_insc' => $id, 'idpag' => (int) ($result['idpag'] ?? 0),
                'amount' => (string) ($result['amount'] ?? ''),
                'fingerprint' => (string) ($result['fingerprint'] ?? ''),
                'course' => $result['course'] ?? [],
                'can_start_redsys' => false,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } else {
            echo json_encode([
                'ok' => true,
                'uuid_auth' => (string) ($result['uuid_auth'] ?? ''),
                'status' => 'PREPARED_NOT_PAYABLE',
                'amount' => (string) ($result['amount'] ?? ''),
                'can_start_redsys' => false,
                'idempotency_reused' => (bool) ($result['idempotency_reused'] ?? false),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        return;
    }

    if ($action === 'cancel_withdrawn_debt_link') {
        if (getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') !== '1'
            || ($data['confirmed'] ?? null) !== true
            || !is_string($data['uuid_auth'] ?? null)
            || preg_match('/^[a-f0-9-]{36}$/D', $data['uuid_auth']) !== 1
        ) {
            throw new RuntimeException('Cal confirmar l’anul·lació del nou enllaç', 422);
        }
        $cancelled = $admin->cancelWithdrawnCourseDebtLink(
            $sessionUser, $id, $data['uuid_auth']
        );
        echo json_encode([
            'ok' => true,
            'state' => 'CANCELLED',
            'idempotency_reused' => (bool) ($cancelled['idempotency_reused'] ?? false),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return;
    }

    if ($action === 'publish_withdrawn_debt_link') {
        if (getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') !== '1'
            || ($data['confirmed'] ?? null) !== true
            || !is_string($data['uuid_auth'] ?? null)
        ) {
            throw new RuntimeException('Publicació no autoritzada', 422);
        }
        $published = $admin->publishWithdrawnCourseDebtLink(
            $sessionUser, $id, $data['uuid_auth']
        );
        echo json_encode([
            'ok' => true, 'state' => $published['state'],
            'url' => $published['url'],
            'expires_at' => $published['expires_at'],
            'can_start_redsys' => false,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return;
    }

    if ($action !== 'block_original_course_link'
        || ($data['confirmed'] ?? null) !== true
    ) {
        throw new RuntimeException('Explicit payment link block confirmation is required', 422);
    }
    $idpag = $data['idpag'] ?? null;
    if (!is_int($idpag) || $idpag <= 0) {
        throw new RuntimeException('Invalid original payment IDPAG', 422);
    }
    $reason = $data['reason_code'] ?? null;
    $source = $data['source_type'] ?? 'CURS';
    if (!is_string($reason) || !is_string($source)) {
        throw new RuntimeException('Invalid original payment link scope', 422);
    }
    // PAYER_TRANSFER intentionally remains a separate atomic group workflow.
    $result = $admin->blockOriginalCourseLink(
        $sessionUser, $id, $idpag, $reason, $source
    );
    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'blocked' => true,
        'idempotency_reused' => (bool) ($result['idempotency_reused'] ?? false),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = $code >= 400 && $code <= 499 ? $code : 503;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status === 503
            ? 'SIF link administration is unavailable'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    // Restore the current Intranet session format, keeping existing object
    // identity and avoiding unintentional mutation of other session data.
    if (is_object($sessionUser)) {
        $_SESSION['usuari'] = serialize($sessionUser);
    }
    if (is_object($sessionIntranet)) {
        $_SESSION['intranet'] = serialize($sessionIntranet);
    }
}
