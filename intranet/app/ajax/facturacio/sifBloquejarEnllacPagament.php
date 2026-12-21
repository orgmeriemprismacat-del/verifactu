<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/IntranetPaymentLinkFailure.php';

/**
 * Authorized Intranet DEV endpoint for CURS and grouped invitation lifecycle.
 * Debt issuance, school payer changes and fiscal operations have their own
 * separate policies; this route must never be an administrative bypass.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo '{"ok":false,"error":"Method not allowed"}';
    return;
}
$root = dirname(__DIR__, 3);
$sessionUser = null;
$csrfFailure = false;
$stage = 'INTRA_BOOTSTRAP';

try {
    if (!@chdir($root)) {
        throw new RuntimeException('Intranet runtime unavailable', 503);
    }
    require_once $root . '/app/IntranetPaymentLinkAuthorization.php';
    require_once $root . '/app/IntranetPaymentLinkCsrf.php';
    require_once $root . '/app/SifPaymentLinkAdminService.php';

    // The bootstrap revalidates current roles/credential against intra_dev.
    $stage = 'INTRA_AUTHORIZATION';
    $sessionUser = IntranetPaymentLinkAuthorization::open();
    $stage = 'INTRA_ORIGIN';
    IntranetPaymentLinkAuthorization::assertSameOrigin();

    // Decode a bounded JSON body BEFORE comparing CSRF transports; never
    // execute business logic until session, origin and every supplied token pass.
    $stage = 'INTRA_REQUEST_BODY';
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '' || strlen($raw) > 4096) {
        throw new RuntimeException('JSON d’entrada no vàlid', 422);
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('JSON d’entrada no vàlid', 422);
    }
    $stage = 'INTRA_CSRF';
    $reason = IntranetPaymentLinkCsrf::rejectionReason(
        $_SESSION[IntranetPaymentLinkCsrf::SESSION_KEY] ?? null,
        $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null,
        $data[IntranetPaymentLinkCsrf::BODY_KEY] ?? null
    );
    if ($reason !== null) {
        $csrfFailure = true;
        // Do not log any session ID, token, user identity or payment data.
        error_log('INTRA_PAYMENT_LINK_CSRF_DENIED reason=' . $reason
            . ' cookie_present=' . (isset($_COOKIE[session_name()]) ? '1' : '0'));
        throw new RuntimeException('CSRF de la intranet no vàlid', 403);
    }
    if (!isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        error_log('INTRA_PAYMENT_LINK_CSRF_BODY_ONLY');
    }
    $stage = 'INTRA_VALIDATION';
    $_SESSION['dev_seen_at'] = time();
    if (($data['action']??null)==='grouped_invitation') {
        $stage='SIF_GROUPED_INVITATION';
        require_once $root.'/app/GroupedPaymentInvitationAdmin.php';
        $request=GroupedPaymentInvitationAdmin::request($data);
        $result=(new GroupedPaymentInvitationAdmin())->execute($sessionUser,$request);
        echo json_encode(['ok'=>true,'result'=>$result],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return;
    }
    $idInsc = $data['id_insc'] ?? null;
    $idpag = $data['idpag'] ?? null;
    $action = $data['action'] ?? null;
    if (!is_int($idInsc) || $idInsc < 1
        || !is_int($idpag) || $idpag < 1
        || !is_string($action)
        || !in_array($action, ['preview_original_course_link','block_original_course_link'], true)) {
        throw new RuntimeException('Identitat de l’enllaç o acció no vàlida', 422);
    }

    $admin = new SifPaymentLinkAdminService();
    if ($action === 'preview_original_course_link') {
        $stage = 'SIF_PREVIEW';
        $verified = $admin->previewOriginalCourseLink($sessionUser, $idInsc, $idpag);
        echo json_encode([
            'ok' => true, 'read_only' => true,
            'anchor_enrollment_id' => $idInsc,
            'idpag' => $idpag,
            'link_blocked' => (bool) ($verified['link_blocked'] ?? false),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return;
    }

    if ($action === 'read_original_economics') {
        // This read does not authorize a new CHARGE or infer a debt from WEB.
        $stage = 'SIF_ECONOMICS';
        $result = $admin->viewOriginalCourseEconomics($sessionUser, $idInsc);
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
            'anchor_enrollment_id' => $idInsc,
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
        $stage = 'SIF_WITHDRAWN_DEBT';
        $result = $admin->manageWithdrawnCourseDebt(
            $sessionUser, $idInsc, $prepare ? 'prepare' : 'preview',
            $prepare ? $fingerprint : null
        );
        if (!$prepare) {
            echo json_encode([
                'ok' => true, 'read_only' => true,
                'id_insc' => $idInsc, 'idpag' => (int) ($result['idpag'] ?? 0),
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
        if (($data['confirmed'] ?? null) !== true
            || !is_string($data['uuid_auth'] ?? null)
            || preg_match('/^[a-f0-9-]{36}$/D', $data['uuid_auth']) !== 1
        ) {
            throw new RuntimeException('Cal confirmar l’anul·lació del nou enllaç', 422);
        }
        $stage = 'SIF_CANCEL_WITHDRAWN';
        $cancelled = $admin->cancelWithdrawnCourseDebtLink(
            $sessionUser, $idInsc, $data['uuid_auth']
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
        $stage = 'SIF_PUBLISH_WITHDRAWN';
        $published = $admin->publishWithdrawnCourseDebtLink(
            $sessionUser, $idInsc, $data['uuid_auth']
        );
        echo json_encode([
            'ok' => true, 'state' => $published['state'],
            'url' => $published['url'],
            'expires_at' => $published['expires_at'],
            'can_start_redsys' => false,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return;
    }

    if (($data['confirmed'] ?? null) !== true
        || ($data['source_type'] ?? null) !== 'CURS'
        || !is_string($data['reason_code'] ?? null)
        || !in_array($data['reason_code'],
            ['WITHDRAWAL', 'COURSE_CHANGE', 'ADMIN_INVALIDATION'], true)) {
        throw new RuntimeException('Cal confirmar el motiu i l’anul·lació de l’enllaç', 422);
    }
    $stage = 'SIF_BLOCK';
    $result = $admin->blockOriginalCourseLink(
        $sessionUser, $idInsc, $idpag, $data['reason_code'], 'CURS'
    );
    if (($result['blocked'] ?? null) !== true) {
        throw new RuntimeException('SIF no ha confirmat el bloqueig', 409);
    }
    echo json_encode([
        'ok' => true, 'blocked' => true,
        'idempotency_reused' => (bool) ($result['idempotency_reused'] ?? false),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401,403,405,409,422], true) ? $code : 503;
    http_response_code($status);
    $reference = bin2hex(random_bytes(8));
    $failureReason = IntranetPaymentLinkFailure::reason($error, $stage);
    // Safe, private diagnostics: no actor, IDPAG, raw request, token or exception message.
    error_log('INTRA_PAYMENT_LINK_ACTION_FAILURE ref=' . $reference
        . ' stage=' . $stage . ' reason=' . $failureReason
        . ' http=' . $status . ' class=' . get_class($error)
        . ' code=' . $code);
    $response = [
        'ok' => false,
        'error' => $status === 503
            ? IntranetPaymentLinkFailure::publicMessage($failureReason, $reference)
            : $error->getMessage(),
        'reference' => $reference,
    ];
    if ($status === 503) {
        $response['error_code'] = $failureReason;
    }
    if ($csrfFailure) {
        $response['error_code'] = IntranetPaymentLinkCsrf::ERROR_CODE;
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (is_object($sessionUser) && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['usuari'] = serialize($sessionUser);
    }
}
