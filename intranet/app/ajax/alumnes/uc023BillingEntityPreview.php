<?php
declare(strict_types=1);

// Staged billing-directory READ-ONLY endpoint. Never enabled by an env flag:
// the independent HTTP 503 must be explicitly reviewed after MySQL/ACL/CSRF.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','read_only'=>true,
    'fiscal_snapshot_confirmed'=>false,'economic_mutation_performed'=>false],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;

// Unreachable staging below the release fence.
$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
require_once $root . '/Uc002PaymentAccess.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/Uc023BillingEntityReadModel.php';

$db = null;
try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        throw new RuntimeException('Només POST és admès', 405);
    }
    Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE, $_SERVER);
    $data = Uc002PaymentAccess::readJson(
        (string) file_get_contents('php://input', false, null, 0, 4097),
        (string) ($_SERVER['CONTENT_TYPE'] ?? '')
    );
    if (count($data) !== 2 || !isset($data['action'])) {
        throw new InvalidArgumentException('Consulta fiscal invàlida', 422);
    }
    $db = new ConnexioIntranet();
    $db->connectarBD();
    $model = new Uc023BillingEntityReadModel();
    if ($data['action'] === 'SEARCH' && array_keys($data) === ['action', 'search']) {
        $result = ['entities' => $model->search($db, $data['search'])];
    } elseif ($data['action'] === 'DETAIL' && array_keys($data) === ['action', 'entity_id']) {
        $result = ['proposal' => $model->lookup($db, $data['entity_id'])];
    } else {
        throw new InvalidArgumentException('Acció de consulta no admesa', 422);
    }
    http_response_code(200);
    echo json_encode(['ok'=>true,'read_only'=>true,'fiscal_snapshot_confirmed'=>false] + $result,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $code = (int) $e->getCode();
    if ($code < 400 || $code > 599) $code = 503;
    http_response_code($code);
    echo json_encode(['ok'=>false,'read_only'=>true,'fiscal_snapshot_confirmed'=>false,
        'economic_mutation_performed'=>false,
        'error'=>$code >= 500 ? 'No es poden consultar les dades fiscals' : $e->getMessage()],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if ($db instanceof ConnexioIntranet) $db->desconectarBD();
}
