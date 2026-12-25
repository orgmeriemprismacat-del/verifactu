<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require_once $root.'/IntranetSectionAccess.php';
require_once $root.'/IntranetMutationCsrf.php';
require_once $root.'/IntranetTpvCsvReader.php';
require_once $root.'/IntranetTpvReconciliationInput.php';
require_once $root.'/IntranetTpvReconciliationResult.php';
require_once $root.'/inc/comprovarSessio.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    IntranetMutationCsrf::assertValid('analitzador_tpv', $_SERVER);
    $route = '/facturacio/analitzador-tpv/';
    $user = IntranetSectionAccess::authorize((bool)($configOk ?? false), $route);
    [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
    $action = $_POST['action'] ?? '';
    $enabled = getenv('SIF_ENV') === 'development' && getenv('INTRA_TPV_RECONCILE_DEV_ENABLED') === '1';
    if ($action === 'ANALYZE') {
        unset($_SESSION['tpv_analysis']);
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException('Fitxer CSV no vàlid.', 422);
        }
        $parsed = IntranetTpvCsvReader::read($file['tmp_name']);
        require_once $root.'/ConnexioGestio.php';
        require_once $root.'/IntranetTpvLegacyReader.php';
        if (count($parsed['rows']) > 5000) throw new InvalidArgumentException('Màxim 5.000 registres per consulta històrica.', 422);
        // Historical factures belong to GESTIO, never to the session WEB reader.
        // Use the independently configured read-only history connection; no fallback.
        $historyReader = new ConnexioGestio();
        try {
            $historyReader->connectarBD();
            $historical = (new IntranetTpvLegacyReader($historyReader))->findMany($parsed['rows']);
        } finally {
            $historyReader->desconectarBD();
        }
        foreach ($parsed['rows'] as $i => &$row) {
            $row = array_replace($row, $historical[$i]);
        }
        unset($row);
        $attempt = bin2hex(random_bytes(16));
        $prepared = IntranetTpvReconciliationInput::build($parsed, $attempt);
        $_SESSION['tpv_analysis'] = ['actor'=>$actor,'attempt'=>$attempt,'expires'=>time()+900,'payload'=>$prepared['payload']];
        $result = ['attempt_id'=>$attempt,'rows'=>$parsed['rows'],'can_reconcile'=>$enabled && $prepared['payload'] !== null,'has_movements'=>$prepared['payload'] !== null];
    } elseif ($action === 'RECONCILE') {
        IntranetSectionAccess::authorize((bool)($configOk ?? false), $route, IntranetSectionAccess::WRITE);
        $entry = $_SESSION['tpv_analysis'] ?? null;
        if (!is_array($entry) || $entry['actor'] !== $actor || $entry['expires'] < time() || !is_string($_POST['attempt_id'] ?? null) || !hash_equals($entry['attempt'], $_POST['attempt_id']) || !is_array($entry['payload'])) {
            throw new RuntimeException('Torna a analitzar el fitxer.', 409);
        }
        // Release fence: UC-086 persists reconciliation results. Enable only after DEV acceptance.
        if (!$enabled) throw new RuntimeException('Conciliació temporalment desactivada.', 503);
        require_once $root.'/SifInternalApiClient.php';
        $reply = (new SifInternalApiClient())->reconcileTpvFile($actor, $roles, $entry['payload']);
        $result = IntranetTpvReconciliationResult::project($reply, $entry['payload']);
        // Retain the same payload and idempotency key for retries within this session.

    } else {
        throw new InvalidArgumentException('Acció no vàlida.', 422);
    }
    echo json_encode(['ok'=>true,'result'=>$result], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $status = (int)$e->getCode();
    if ($e instanceof InvalidArgumentException && $status === 0) $status = 422;
    if ($status < 400 || $status > 599) $status = 503;
    http_response_code($status);
    echo json_encode(['ok'=>false,'error'=>$status>=500?'Operació temporalment no disponible':$e->getMessage()], JSON_UNESCAPED_UNICODE);
}
