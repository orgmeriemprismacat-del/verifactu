<?php
declare(strict_types=1);
// Pure offline assertions. No network, DB, orders, approvals or payment effects.
require_once __DIR__.'/../app/SifPaymentLinkAdminService.php';
$n=0;
function verify(bool $condition):void {global $n;if (!$condition) throw new RuntimeException('Assertion '.($n+1));++$n;}
$failure=static fn(array $result)=>SifPaymentLinkAdminService::previewFailure($result);
foreach ([
    ['Cross-channel fence not qualified; retry original operation','FENCE_UNQUALIFIED'],
    ['Intranet payment-link authorization lookup failed','INTRA_ACL_UNAVAILABLE'],
    ['Intranet database identity unreadable','INTRA_ACL_UNAVAILABLE'],
    ['Intranet actor lookup failed','INTRA_ACL_UNAVAILABLE'],
    ['Intranet payment-link ACL unavailable','INTRA_ACL_UNAVAILABLE'],
    ['private raw text','PAY_RESPONSE_UNVERIFIED'],
] as [$raw,$expected]) {
    $e=$failure(['_http_status'=>503,'error'=>$raw]);
    verify($e->diagnostic===$expected && $e->getCode()===503 && $e->reference===null);
    verify(!str_contains($e->getMessage(),$raw));
}
foreach (['FENCE_UNQUALIFIED','INTRA_ACL_UNAVAILABLE','CONFIG_FAILED','SIF_DB_FAILED','AUTH_FAILED',
    'REQUEST_FAILED','INTRA_DB_FAILED','WEB_DB_FAILED','ACL_FAILED','PREVIEW_FAILED'] as $reason) {
    $e=$failure(['_http_status'=>503,'diagnostic'=>$reason,'reference'=>'0123456789abcdef']);
    verify($e->diagnostic===$reason && $e->reference==='0123456789abcdef' && $e->getCode()===503);
}
$e=$failure(['_http_status'=>403,'diagnostic'=>"secret\nmalformed",'reference'=>'arbitrary-reference']);
verify($e->diagnostic==='ACL_FAILED' && $e->reference===null && $e->getCode()===409);
$e=$failure(['_http_status'=>401,'error'=>['arbitrary']]);
verify($e->diagnostic==='AUTH_FAILED' && $e->getCode()===409);
$e=SifPaymentLinkAdminService::previewFailure(['_http_status'=>409,'diagnostic'=>'REQUEST_FAILED','reference'=>'0123456789abcdef'],true);
verify($e->getCode()===409 && $e->diagnostic==='REQUEST_FAILED' && $e->reference==='0123456789abcdef');
foreach ([401,403] as $status) {
    $e=SifPaymentLinkAdminService::previewFailure(['_http_status'=>$status],true);
    verify($e->getCode()===$status);
}
$e=$failure(['_http_status'=>200,'ok'=>true,'idpag'=>123]);
verify($e->diagnostic==='PAY_RESPONSE_UNVERIFIED' && $e->getCode()===409);
$e=$failure(['_http_status'=>503,'diagnostic'=>'PREVIEW_FAILED','reference'=>str_repeat('a',32)]);
verify($e->diagnostic==='PREVIEW_FAILED' && $e->reference===null);
$command=file_get_contents(__DIR__.'/../app/IntranetCancellationCommand.php');
verify(str_contains($command,"\$review['pay_clear']=\$blocked===false;"));
verify(str_contains($command,"if (\$blocked!==false) \$review['issues'][]="));
verify(str_contains($command,"\$review['pay_diagnostic']=\$failure instanceof IntranetPaymentLinkPreviewFailure"));
echo "PASS $n payment-link diagnostic and fail-closed assertions\n";
