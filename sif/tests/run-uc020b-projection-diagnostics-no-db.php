<?php
declare(strict_types=1);

/**
 * UC020b projection failures are distinguishable without exposing secrets.
 * No HTTP request, PDO connection, case mutation or SMTP.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Http/Uc020bProjectionFailureDiagnostic.php';
require dirname(__DIR__,2).'/intranet/app/IntranetSensitiveDiscountProjectionDiagnostic.php';

use Prisma\Sif\Http\Uc020bProjectionFailureDiagnostic as PayDiagnostic;

$passed=0;
$check=static function(bool $ok,string $message) use (&$passed):void {
    if(!$ok)throw new RuntimeException('FAIL '.$message);
    ++$passed;
};
$intra=[IntranetSensitiveDiscountProjectionDiagnostic::class,'reason'];
$pay=[PayDiagnostic::class,'reason'];
foreach([
    ['INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED',403,'APARTATS_EDIT_DENIED'],
    ['UC020b session confirmation is missing.',403,'CSRF_REJECTED'],
    ['UC020B_PROJECTION_UPSTREAM_HTTP_403',403,'UPSTREAM_HTTP_403'],
    ['UC020B_PROJECTION_UPSTREAM_HTTP_503',503,'UPSTREAM_HTTP_503'],
    ['UC020B_PROJECTION_UPSTREAM_JSON_INVALID',503,'UPSTREAM_JSON_INVALID'],
    ['UC020B_PROJECTION_UPSTREAM_REPLY_INVALID',503,'UPSTREAM_REPLY_INVALID'],
] as [$message,$status,$expected]) {
    $check($intra(new RuntimeException($message,$status))===$expected,'INTRA '.$expected);
}
foreach([
    ['Authenticated Intranet discount assertion required.',403,'INTRA_HMAC_ASSERTION_DENIED'],
    ['Current Intranet discount section permission denied.',403,'INTRA_APARTATS_PERMISSION_DENIED'],
    ['UC020b case is not a resolved documentary enrollment.',403,'CASE_NOT_RESOLVED_OR_NOT_INSCRIPCIO'],
    ['UC020b case is not a trusted pending documentary origin.',403,'CASE_ORIGIN_REJECTED'],
    ['UC020b authenticated roles invalid.',403,'SIGNED_ROLES_INVALID'],
    ['UC020b projection actor role is not permitted.',403,'PROJECTION_ROLE_DENIED'],
    ['UC020b projection business request belongs to another case or does not exist.',403,'REQUEST_ID_BINDING_DENIED'],
    ['UC020b staff projection section permission denied.',403,'PROJECTION_ACTION_ACL_DENIED'],
    ['UC020b commercial authority provider not installed.',503,'COMMERCIAL_PROVIDER_MISSING'],
    ['UC020b WEB transactional tables not installed/verified.',503,'WEB_TRANSACTIONAL_TABLES_UNAVAILABLE'],
    ['UC020b WEB engine metadata query failed.',503,'WEB_ENGINE_METADATA_QUERY_FAILED'],
    ['Enrollment payment flow lock insert unavailable',503,'ENROLLMENT_FLOW_LOCK_INSERT_FAILED'],
    ['Enrollment payment flow lock unavailable',503,'ENROLLMENT_FLOW_LOCK_UNAVAILABLE'],
    ['UC020b payment fence lookup unavailable.',503,'PAYMENT_FENCE_LOOKUP_UNAVAILABLE'],
    ['UC020b all-channel payment fence is not proven.',503,'PAYMENT_FENCE_NOT_PROVEN'],
    ['UC020b economic ledger unavailable.',503,'ECONOMIC_LEDGER_UNAVAILABLE'],
    ['UC020b canonical source lookup unavailable.',503,'CANONICAL_SOURCE_UNAVAILABLE'],
    ['UC020b WEB writer quote is not freshly confirmed.',503,'WEB_FRESH_QUOTE_UNAVAILABLE'],
    ['UC020b WEB CAS execution unavailable.',503,'WEB_CAS_EXECUTION_UNAVAILABLE'],
    ['UC020b WEB receipt execution unavailable.',503,'WEB_RECEIPT_WRITE_UNAVAILABLE'],
    ['UC020b WEB receipt tables are not transactional.',503,'WEB_RECEIPT_TABLES_NOT_TRANSACTIONAL'],
    ['UC020b durable WEB enrollment/receipt is missing or ambiguous.',409,'WEB_RECEIPT_MISSING_OR_AMBIGUOUS'],
    ['UC020b persisted WEB receipt differs from the authorized projection.',409,'WEB_RECEIPT_BINDING_MISMATCH'],
    ['UC020b WEB receipt and current enrollment are not reconciled.',409,'WEB_RECEIPT_ENROLLMENT_MISMATCH'],
    ['UC020b review/projection work is absent or contradictory.',409,'SIF_REVIEW_PROJECTION_STATE_MISMATCH'],
    ['UC020b current trusted quote diverges from the projected offer.',409,'SIF_TRUSTED_QUOTE_DRIFT'],
    ['UC020b WEB receipt query execution unavailable.',503,'WEB_RECEIPT_QUERY_FAILED'],
    ['UC020b cannot begin verified WEB read transaction.',503,'WEB_RECEIPT_READ_TRANSACTION_UNAVAILABLE'],
    ['UC020b SIF reconciliation SELECT failed.',503,'SIF_RECONCILE_SELECT_FAILED'],
    ['UC020b SIF reconciliation fetch failed.',503,'SIF_RECONCILE_FETCH_FAILED'],
    ['UC020b projection completion SQL failed.',503,'SIF_PROJECTION_FINISH_UPDATE_FAILED'],
    ['UC020b review completion SQL failed.',503,'SIF_REVIEW_FINISH_UPDATE_FAILED'],
    ['UC020b catalogue clock unavailable.',503,'CATALOGUE_CLOCK_UNAVAILABLE'],
    ['UC020b WEB/SIF projection rows fetch failed.',503,'WEB_SIF_PROJECTION_ROWS_FETCH_FAILED'],
    ['UC020b cannot begin WEB writer transaction.',503,'WEB_TRANSACTION_START_UNAVAILABLE'],
    ['UC020b WEB commit outcome requires durable receipt reconciliation.',409,'WEB_COMMIT_OUTCOME_UNCERTAIN'],
] as [$message,$status,$expected]) {
    $check($pay(new RuntimeException($message,$status))===$expected,'PAY '.$expected);
}
$check($intra(new RuntimeException('SECRET:raw-dni',403))==='AUTHORIZATION_REJECTED',
    'INTRA unexpected message is never logged');
$check($pay(new RuntimeException('SECRET:raw-dni',403))==='AUTHORIZATION_REJECTED',
    'PAY unexpected message is never logged');

$root=dirname(__DIR__,2);
$intraController=file_get_contents($root.'/intranet/app/ajax/alumnes/projectSensitiveDiscountPrice.php');
$payController=file_get_contents($root.'/sif/public/api/discount-sensitive/projection.php');
$client=file_get_contents($root.'/intranet/app/SifInternalUC020bProjectionClient.php');
$check(is_string($intraController)
    && str_contains($intraController,'IntranetSensitiveDiscountProjectionDiagnostic::report(')
    && str_contains($intraController,"\$uc020bProjectionPhase = 'SECTION_ACL'")
    && str_contains($intraController,"\$uc020bProjectionPhase = 'CSRF'")
    && str_contains($intraController,"\$uc020bProjectionPhase = 'PAY_REQUEST'"),
    'INTRA logs each failure boundary');
$check(is_string($payController)
    && str_contains($payController,'Uc020bProjectionFailureDiagnostic::report(')
    && str_contains($payController,"\$uc020bProjectionPhase = 'INTRA_APARTATS'")
    && str_contains($payController,"\$uc020bProjectionPhase = 'APPLICATION'"),
    'PAY logs ACL vs commercial case failure phase');
$httpPos=is_string($client)?strpos($client,'if($http!==200)'):false;
$parsePos=is_string($client)?strpos($client,'json_decode($response'):false;
$check($httpPos!==false && $parsePos!==false && $httpPos<$parsePos,
    'SIF 403 retains upstream status before JSON parse');
$check(!str_contains((string)$intraController,'error_log($e->getMessage())')
    && !str_contains((string)$payController,'error_log($error->getMessage())'),
    'No raw exception messages in private logs');
echo 'UC020b projection diagnostics: '.$passed." PASS / 0 FAIL (offline).\n";
