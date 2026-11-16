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
