<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/PaymentReconciliationContext.php';
require_once $root . '/SifReconciliationClient.php';
require_once $root . '/IdpagInspectionResponseGuard.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('Mètode no admès', 405);
    [$actor, $roles] = PaymentReconciliationContext::actor(PaymentReconciliationContext::IDPAG_ROUTE);
    PaymentReconciliationContext::assertPost($_POST);
    $input = ['action' => $_POST['action'] ?? '', 'correlation_id' => 'IDPAG|' . bin2hex(random_bytes(16))];
    if ($input['action'] === 'inspect_idpag') {
        $input['idpag'] = $_POST['idpag'] ?? null;
    } elseif ($input['action'] === 'search_idpag_candidates') {
        $input['after_idpag'] = $_POST['after_idpag'] ?? '0';
        $input['limit'] = 25;
    } else {
        throw new InvalidArgumentException('Consulta no admesa', 422);
    }
    $response = (new SifReconciliationClient())->inspect($actor, $roles, $input);
    $status = (int) ($response['_http_status'] ?? 0);
    if ($status !== 200 || ($response['ok'] ?? false) !== true || ($response['diagnostic_only'] ?? false) !== true) {
        throw new RuntimeException('Consulta SIF no disponible', in_array($status, [401, 403, 409, 422, 503], true) ? $status : 502);
    }
    IdpagInspectionResponseGuard::validate($response, $input);
    unset($response['_http_status']);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 405, 409, 422, 502, 503], true) ? $code : 503;
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $status >= 500 ? 'Consulta no disponible' : $error->getMessage()], JSON_UNESCAPED_UNICODE);
}
