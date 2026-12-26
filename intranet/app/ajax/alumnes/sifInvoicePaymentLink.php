<?php
declare(strict_types=1);
$root=dirname(__DIR__,3);
chdir($root);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo '{"ok":false}';return;}
require_once $root.'/app/LegacyInvoiceReadContext.php';
require_once $root.'/app/LegacyInvoiceMutationAuthorization.php';
require_once $root.'/app/SifAuthenticatedActor.php';
require_once $root.'/app/SifRectificationAccess.php';
require_once $root.'/app/SifInternalApiClient.php';
$user=null;$intranet=null;
try{
    [$user,$intranet]=LegacyInvoiceReadContext::open('/alumnes/factura/');
    if(getenv('SIF_ENV')!=='development'||getenv('SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED')!=='1')throw new RuntimeException('Disabled',503);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $actor=SifRectificationAccess::resolve($user,$intranet);
    SifRectificationAccess::assertCsrf($_SERVER);
    if(!preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD',trim((string)($_SERVER['CONTENT_TYPE']??''))))throw new RuntimeException('Media type',415);
    $raw=file_get_contents('php://input',false,null,0,8193);
    if(!is_string($raw)||strlen($raw)>8192)throw new RuntimeException('Body',413);
    $p=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($p)||array_diff(array_keys($p),['uuid_factura','action','version','command'])
        ||!is_string($p['uuid_factura']??null)||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$p['uuid_factura'])
        ||!in_array($p['action']??null,['READ','PUBLISH','ROTATE','REVOKE','RESEND','RECOVER'],true)||!is_int($p['version']??null)||$p['version']<0
        ||($p['action']==='RESEND'&&(!is_string($p['command']??null)||!preg_match('/^[a-f0-9-]{36}$/D',$p['command']))))throw new RuntimeException('Invalid command',422);
    $response=(new SifInternalApiClient())->manageInvoicePaymentLink($actor['actor_id'],$actor['roles'],$p);
    $status=$response['_http_status']??502;
    if($status!==200||($response['ok']??null)!==true||!is_array($response['result']??null))throw new RuntimeException('Unavailable',$status===200?502:(int)$status);
    echo json_encode(['ok'=>true,'result'=>$response['result']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $e){
    $status=(int)$e->getCode();http_response_code(in_array($status,[401,403,409,413,415,422,503],true)?$status:502);
    echo '{"ok":false,"status":"INVOICE_PAYMENT_LINK_UNAVAILABLE"}';
}finally{LegacyInvoiceReadContext::persist($user,$intranet);}
