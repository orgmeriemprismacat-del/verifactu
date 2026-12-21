<?php
declare(strict_types=1);
require_once __DIR__.'/../app/GroupedPaymentInvitationAdmin.php';
function ensure(bool $condition): void {
    if (!$condition) throw new RuntimeException('Unexpected result');
}
function rejected(callable $fn,int $code): void {
    try { $fn(); } catch (RuntimeException $e) { ensure($e->getCode()===$code); return; }
    throw new RuntimeException('Unsafe request accepted');
}
$base=['action'=>'grouped_invitation','source'=>'PACK','idpag'=>'9007199254740993','command'=>'READ'];
$r=GroupedPaymentInvitationAdmin::request($base);
ensure($r===['source'=>'PACK','idpag'=>9007199254740993,'action'=>'READ']);
foreach ([['idpag'=>1],['idpag'=>'01'],['idpag'=>'9223372036854775808'],['source'=>'TALLER'],
         ['expected_version'=>'0'],['confirmed'=>true],['amount'=>'1']] as $bad)
    rejected(fn()=>GroupedPaymentInvitationAdmin::request(array_replace($base,$bad)),422);
$rotate=array_replace($base,['command'=>'ROTATE','expected_version'=>'9007199254740995','confirmed'=>true]);
$command=GroupedPaymentInvitationAdmin::request($rotate);
ensure($command['expected_version']===9007199254740995);
rejected(fn()=>GroupedPaymentInvitationAdmin::request(array_replace($rotate,['confirmed'=>'true'])),422);
$state=['source'=>'PACK','idpag'=>$r['idpag'],'version'=>9007199254740996,'status'=>'ROTATED',
    'url'=>'https://pay-dev.prisma.cat/pagaments/gp4.PACK.9007199254740996.synthetic_token',
    'expires_at'=>gmdate(DATE_ATOM,time()+600),'can_rotate'=>true,'can_revoke'=>true,'ignored'=>'not exported'];
$reply=['_http_status'=>200,'ok'=>true,'result'=>$state];
$out=GroupedPaymentInvitationAdmin::response($command,$reply);
ensure($out['version']==='9007199254740996'&&$out['idpag']===$base['idpag']&&!isset($out['ignored']));
foreach ([['idpag'=>1],['source'=>'GRUP'],['version'=>0],['url'=>'https://example.invalid'],
          ['expires_at'=>gmdate(DATE_ATOM,time()-1)]] as $bad)
    rejected(fn()=>GroupedPaymentInvitationAdmin::response($command,array_replace($reply,['result'=>array_replace($state,$bad)])),503);
rejected(fn()=>GroupedPaymentInvitationAdmin::response($command,['_http_status'=>409]),409);
echo "PASS grouped invitation request/response contract\n";
