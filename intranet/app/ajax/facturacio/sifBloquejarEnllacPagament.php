<?php
declare(strict_types=1);

/**
 * Authorized Intranet DEV endpoint for the original CURS link only.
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

try {
    if (!@chdir($root)) {
        throw new RuntimeException('Intranet runtime unavailable', 503);
    }
    require_once $root . '/app/IntranetPaymentLinkAuthorization.php';
    require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
    require_once $root . '/app/SifPaymentLinkAdminService.php';

    // The bootstrap revalidates current roles/credential against intra_dev.
    $sessionUser = IntranetPaymentLinkAuthorization::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();

    $csrfSession = $_SESSION['csrf_sif_link_admin'] ?? null;
    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!is_string($csrfSession) || !is_string($csrfHeader)
        || strlen($csrfSession) !== 64 || strlen($csrfHeader) !== 64
        || !hash_equals($csrfSession, $csrfHeader)) {
        throw new RuntimeException('CSRF de la intranet no vàlid', 403);
    }
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '' || strlen($raw) > 4096) {
        throw new RuntimeException('JSON d’entrada no vàlid', 422);
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('JSON d’entrada no vàlid', 422);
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
        $verified = $admin->previewOriginalCourseLink($sessionUser, $idInsc, $idpag);
        echo json_encode([
            'ok' => true, 'read_only' => true,
            'anchor_enrollment_id' => $idInsc,
            'idpag' => $idpag,
            'link_blocked' => (bool) ($verified['link_blocked'] ?? false),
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
    echo json_encode([
        'ok' => false,
        'error' => $status === 503 ? 'El servei SIF no està disponible.'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (is_object($sessionUser) && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['usuari'] = serialize($sessionUser);
    }
}
