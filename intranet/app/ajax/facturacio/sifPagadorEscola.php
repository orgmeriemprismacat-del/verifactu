<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new RuntimeException('Petició POST requerida', 405);
    }
    $root = dirname((dirname(__DIR__, 3) . '/ajax/facturacio'), 2);
    require_once $root . '/SifSchoolPayerAdminAccess.php';
    require_once $root . '/SifPaymentLinkAdminService.php';
    $user = SifSchoolPayerAdminAccess::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid('school_payer_admin', $_SERVER);
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '' || strlen($raw) > 8192) {
        throw new RuntimeException('Petició invàlida', 422);
    }
    $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException('Petició invàlida', 422);
    }
    if (($data['action'] ?? null) === 'commit') {
        if (($data['confirmed'] ?? null) !== true) {
            throw new RuntimeException('Cal confirmar la decisió administrativa', 422);
        }
        unset($data['confirmed']);
    }
    $result = (new SifPaymentLinkAdminService())->manageGroupSchoolPayer($user, $data);
    echo json_encode(['ok' => true, 'result' => $result],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = $code >= 400 && $code <= 499 ? $code : 503;
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $status === 503
        ? 'Gestió del pagador escolar no disponible' : $error->getMessage()]);
}
