<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/PendingRefundDiagnostic.php';
require dirname(__DIR__).'/app/RefundRegistrationClient.php';
require dirname(__DIR__).'/app/PendingRefundRoute.php';

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
};
$check(PendingRefundDiagnostic::cause('ACL', new RuntimeException('FAC044_ROUTE_MISSING_OR_AMBIGUOUS',403))
    === 'ACL_ROUTE_MISSING_OR_AMBIGUOUS', 'canonical route failure classified');
$check(PendingRefundDiagnostic::cause('ACL', new RuntimeException('FAC044_ACL_DENIED',403))
    === 'ACL_DENIED', 'ACL denial classified');
$check(PendingRefundDiagnostic::cause('ACL', new RuntimeException('secret-user SQL credentials'))
    === 'ACL', 'unknown message never exposed');
$check(PendingRefundDiagnostic::publicCode('SESSION_CREDENTIAL_MATCH',401)
    === 'FAC044_SESSION_REVALIDATION', 'private credential reason withheld');
$check(PendingRefundDiagnostic::publicCode('SESSION_WEB_CONNECTION',503)
    === 'FAC044_SESSION_WEB_CONNECTION', 'connection stage visible');
foreach (['SIF_ENV'=>'development','INTRA_PENDING_REFUNDS_DEV'=>'1',
    'SIF_INTERNAL_API_SECRET'=>str_repeat('x',32),'SIF_INTERNAL_API_KEY_ID'=>'fixture',
    'SIF_INTERNAL_REFUND_REGISTRATION_API_URL'=>'https://pay-dev.prisma.cat/api/payments/refund-registration.php',
    'SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH'=>'/api/payments/refund-registration.php'] as $name=>$value) {
    putenv($name.'='.$value);
}
foreach ([401,403,404,503] as $status) {
    $client = new RefundRegistrationClient(static fn()=>[$status,'']);
    try {
        $client->pendingCases('fixture',['FAC044_READ'],['action'=>'list']);
        $check(false,'empty response denied');
    } catch (RuntimeException $error) {
        $check($error->getCode()===502 && PendingRefundDiagnostic::cause('QUEUE',$error)
            === 'SIF_HTTP_'.$status.'_INVALID_RESPONSE','upstream HTTP status preserved safely');
    }
}
$client = new RefundRegistrationClient(static fn()=>[200,'{"ok":true,"cases":[]}']);
$result = $client->pendingCases('fixture',['FAC044_READ'],['action'=>'list']);
$check($result['cases']===[] && $result['_http_status']===200,'empty queue is a successful response');
foreach ([PendingRefundRoute::LEGACY, PendingRefundRoute::FACTURACIO] as $route) {
    $check(PendingRefundRoute::unique([$route])===$route, 'single exact catalog route accepted');
}
foreach ([[], [PendingRefundRoute::LEGACY, PendingRefundRoute::FACTURACIO]] as $routes) {
    try { PendingRefundRoute::unique($routes); $check(false,'ambiguous or missing route denied'); }
    catch (RuntimeException $error) { $check($error->getCode()===403,'ACL remains fail closed'); }
}
$page = file_get_contents(dirname(__DIR__).'/app/pages/gestio-devolucions.php');
$acl = file_get_contents(dirname(__DIR__).'/app/LegacyInvoiceReadAuthorization.php');
$routes = file_get_contents(dirname(__DIR__).'/app/PendingRefundRoute.php');
$check(strpos($page, "getenv('INTRA_PENDING_REFUNDS_DEV') !== '1'") < strpos($page,'PendingRefundDiagnostic::report'),
    'master flag still checked before diagnostic');
$check(str_contains($acl,'PendingRefundRoute::databasePolicy($connection->connexio)')
    && str_contains($routes,'WHERE BINARY URL IN (BINARY ?, BINARY ?) LIMIT 2'), 'one exact ACL read');
echo "PASS FAC044 diagnostic: $checks checks (no database)\n";
