<?php
declare(strict_types=1);

// UC-023 WEB -> PAY signed READ-ONLY preflight, never a payment command.
// Remains HTTP 503 before loading session, WEB, HMAC or fiscal dependencies.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE',
    'mutation_performed'=>false,'payment_authorized'=>false,
    'billing_snapshot_confirmed'=>false], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
return;

$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'),2);
require_once $root . '/Uc002PaymentAccess.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/Uc023WebEnrollmentIdpagReader.php';
require_once $root . '/ConnexioWeb.php';
require_once $root . '/SifInternalApiClient.php';
$web = null;
try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        throw new RuntimeException('Només POST és admès',405);
    }
    [$actorId,$roles] = Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE,$_SERVER);
    $request = Uc002PaymentAccess::readJson(
        (string) file_get_contents('php://input',false,null,0,4097),
        (string) ($_SERVER['CONTENT_TYPE'] ?? '')
    );
    if (array_keys($request) !== ['action','id_insc','amount']
        || ($request['action'] ?? null) !== 'PREVIEW_SCOPE'
        || (!is_string($request['id_insc']) && !is_int($request['id_insc']))
        || !is_string($request['amount'])
        || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D',
            $request['amount']) !== 1) {
        throw new InvalidArgumentException('Consulta econòmica invàlida',422);
    }
    $web = new ConnexioWeb();
    $web->connectarBD();
    $identity = (new Uc023WebEnrollmentIdpagReader())->lookup(
        $web,$request['id_insc']
    );
    $response = (new SifInternalApiClient())->resolveUc023EnrollmentScope(
        (string) $actorId,(array) $roles,
        $identity['id_insc'],$identity['idpag'],$request['amount']
    );
    if (($response['_http_status'] ?? null) !== 200
        || ($response['ok'] ?? null) !== true || !is_array($response['scope'] ?? null)) {
        throw new RuntimeException('No es pot acreditar el context SIF',502);
    }
    $scope = $response['scope'];
    [$major, $minor] = array_pad(explode('.', $request['amount'], 2), 2, '');
    $expectedAmount = (int) $major . '.' . str_pad($minor, 2, '0', STR_PAD_RIGHT);
    if (($scope['amount'] ?? null) !== $expectedAmount
        || !is_bool($scope['invoice_already_issued'] ?? null)
        || !is_string($scope['uuid_operation'] ?? null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $scope['uuid_operation']) !== 1) {
        throw new RuntimeException('La identitat o import del rebut SIF no coincideix',409);
    }
    if (($scope['origin'] ?? null) !== 'SIF_FROZEN_COMMERCIAL_SCOPE'
        || ($scope['inscription_id'] ?? null) !== $identity['id_insc']
        || ($scope['idpag'] ?? null) !== $identity['idpag']
        || ($scope['read_only'] ?? null) !== true
        || ($scope['requires_locked_revalidation'] ?? null) !== true
        || ($scope['consistent_snapshot'] ?? null) !== false
        || ($scope['billing_snapshot_confirmed'] ?? null) !== false
        || ($scope['payment_authorized'] ?? null) !== false
        || ($scope['invoice_issuance_authorized'] ?? null) !== false) {
        throw new RuntimeException('Context SIF incoherent; cal revisió',409);
    }
    http_response_code(200);
    echo json_encode(['ok'=>true,'scope'=>$scope,'read_only'=>true,
        'mutation_performed'=>false,'payment_authorized'=>false,
        'billing_snapshot_confirmed'=>false,'retry_payment'=>false],
        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $status=(int) $e->getCode();
    if ($status<400||$status>599) $status=503;
    http_response_code($status);
    echo json_encode(['ok'=>false,'mutation_performed'=>false,
        'payment_authorized'=>false,'billing_snapshot_confirmed'=>false,
        'retry_payment'=>false,
        'error'=>$status>=500?'No es pot validar el context de cobrament SIF':$e->getMessage()],
        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} finally {
    if ($web instanceof ConnexioWeb) $web->desconectarBD();
}
