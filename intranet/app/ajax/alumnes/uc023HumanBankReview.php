<?php
declare(strict_types=1);

// UC-023 human bank-review audit, NOT a payment or invoice endpoint.
// Explicit hard-503 until joint HTTP/MySQL/HMAC/fiscal release approval.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE',
    'review_recorded'=>false,'economic_mutation_performed'=>false,
    'payment_authorized'=>false],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
return;

$root=dirname(__DIR__, 3);
require_once $root.'/app/Uc002PaymentAccess.php';
require_once $root.'/app/IntranetMutationCsrf.php';
require_once $root.'/app/LegacyInvoiceMutationAuthorization.php';
require_once $root.'/app/Uc023WebEnrollmentIdpagReader.php';
require_once $root.'/app/Uc023BankReviewSessionJournal.php';
require_once $root.'/app/ConnexioWeb.php';
require_once $root.'/app/SifInternalApiClient.php';
require_once $root.'/app/PassarPagamentsUc023FormPolicy.php';
require_once $root.'/app/SifUc023HumanBankReviewClient.php';
require_once $root.'/app/PassarPagamentsUc023ConsumerAdapter.php';

$web=null;
$dispatchStarted=false;
try {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST') {
        throw new RuntimeException('Només POST és admès',405);
    }
    [$actorId,$roles]=Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid(Uc002PaymentAccess::CSRF_SCOPE,$_SERVER);
    $request=Uc002PaymentAccess::readJson(
        (string)file_get_contents('php://input',false,null,0,16385),
        (string)($_SERVER['CONTENT_TYPE']??'')
    );
    if (array_keys($request)!==['action','draft']
        || $request['action']!=='RECORD_BANK_REVIEW'
        || !is_array($request['draft'])
        || !is_string($request['draft']['amount']??null)) {
        throw new InvalidArgumentException('Intenció de revisió bancària invàlida',422);
    }
    $draft=$request['draft'];
    foreach (['uuid_operation','idpag','command_id','actor_id','actor_role',
              'bank_evidence_mac','verified_at','verified_by'] as $forbidden) {
        if (array_key_exists($forbidden,$draft)) {
            throw new InvalidArgumentException('La identitat SIF no pot provenir del navegador',422);
        }
    }
    if (!is_array($roles) || $roles===[] || !is_string($actorId) || trim($actorId)==='') {
        throw new RuntimeException('Identitat de gestió no disponible',403);
    }
    $safeRoles=array_values(array_filter($roles,
        static fn(mixed $role): bool=>is_string($role)
          && trim($role)!=='' && trim($role)===$role && strlen($role)<=80));
    if (count($safeRoles)!==count($roles)) {
        throw new RuntimeException('Rols de gestió inconsistents',403);
    }
    $role=$safeRoles[0];
    if (!isset($draft['id_insc']) || !is_string($draft['amount'])) {
        throw new InvalidArgumentException('Falta la matrícula i import originals',422);
    }
    $web=new ConnexioWeb();
    $web->connectarBD();
    $identity=(new Uc023WebEnrollmentIdpagReader())->lookup($web,$draft['id_insc']);
    $sifClient=new SifInternalApiClient();
    $observed=$sifClient->resolveUc023EnrollmentScope(
        $actorId,$safeRoles,$identity['id_insc'],$identity['idpag'],$draft['amount']
    );
    if (($observed['_http_status']??null)!==200
        || ($observed['ok']??null)!==true || !is_array($observed['scope']??null)) {
        throw new RuntimeException('Context del moviment no confirmat al SIF',502);
    }
    $scope=$observed['scope'];
    if (($scope['origin']??null)!=='SIF_FROZEN_COMMERCIAL_SCOPE'
        || ($scope['inscription_id']??null)!==$identity['id_insc']
        || ($scope['idpag']??null)!==$identity['idpag']
        || ($scope['read_only']??null)!==true
        || ($scope['requires_locked_revalidation']??null)!==true
        || ($scope['payment_authorized']??null)!==false
        || ($scope['billing_snapshot_confirmed']??null)!==false
        || !is_bool($scope['invoice_already_issued']??null)
        || !is_string($scope['uuid_operation']??null)) {
        throw new RuntimeException('Context comercial no coherent',409);
    }
    $operator=[
        'authenticated_internal'=>true,'can_register_payment'=>true,
        'actor_id'=>$actorId,'actor_role'=>$role,'roles'=>$safeRoles,
    ];
    $trusted=[
        'authenticated_internal'=>true,'can_register_payment'=>true,
        'actor_id'=>$actorId,'actor_role'=>$role,
        'invoice_already_issued'=>$scope['invoice_already_issued'],
    ];
    $normal=PassarPagamentsUc023FormPolicy::normalize($draft,$trusted);
    if (($scope['amount']??null)!==($normal['receipt']['amount']??null)) {
        throw new RuntimeException('Import bancari i operació SIF no coincideixen',409);
    }
    if (($normal['route']??null)==='RECONCILE_TPV') {
        http_response_code(200);
        echo json_encode(['ok'=>false,'resolution'=>'TPV_RECONCILIATION_REQUIRED',
            'route'=>'UC-025','review_recorded'=>false,'retry_payment'=>false,
            'economic_mutation_performed'=>false],
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        return;
    }
    $identityForJournal=[
        'uuid_operation'=>$scope['uuid_operation'],
        'inscription_id'=>$scope['inscription_id'],'idpag'=>$scope['idpag'],
        'amount'=>$normal['receipt']['amount'],
        'reference'=>$normal['receipt']['reference'],
        'bank'=>$normal['receipt']['bank'],
        'movement_date'=>$normal['receipt']['movement_date'],
    ];
    $scope['command_id']=Uc023BankReviewSessionJournal::reserve(
        $_SESSION,(string)$actorId,$identityForJournal
    );
    // Persist original command before any remote dispatch; a timeout must
    // never generate another command or another human-review claim.
    if (session_status()===PHP_SESSION_ACTIVE && !session_write_close()) {
        throw new RuntimeException('No s’ha pogut custodiar la comanda original',503);
    }
    $dispatchStarted=true;
    $result=(new PassarPagamentsUc023ConsumerAdapter(
        new SifUc023HumanBankReviewClient()
    ))->prepareOrRecord($draft,$operator,$scope);
    if (($result['ok']??null)!==true
        || ($result['resolution']??null)!=='BANK_CHECK_EVIDENCE_RECORDED'
        || !is_string($result['uuid_review']??null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $result['uuid_review'])!==1) {
        throw new RuntimeException('Revisió bancària pendent de conciliació SIF',409);
    }
    http_response_code(200);
    echo json_encode(['ok'=>true,'status'=>'BANK_REVIEW_RECORDED',
        'uuid_review'=>$result['uuid_review'],
        'review_recorded'=>true,'bank_provider_signed'=>false,
        'fiscal_receiver_confirmed'=>false,'economic_mutation_performed'=>false,
        'payment_authorized'=>false,'retry_payment'=>false],
        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    $status=(int)$e->getCode();
    if ($status<400||$status>599) $status=503;
    http_response_code($status);
    echo json_encode(['ok'=>false,'status'=>$dispatchStarted?'REVIEW_UNCONFIRMED':'REVIEW_NOT_DISPATCHED',
        'review_recorded'=>$dispatchStarted?null:false,
        'reconciliation_required'=>$dispatchStarted,
        'retry_payment'=>false,'economic_mutation_performed'=>false,
        'payment_authorized'=>false,
        'error'=>$status>=500?'Cal comprovar la revisió al SIF abans de continuar':$e->getMessage()],
        JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} finally {
    if ($web instanceof ConnexioWeb) $web->desconectarBD();
}
