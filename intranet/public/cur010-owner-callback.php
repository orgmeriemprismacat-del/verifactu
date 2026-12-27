<?php
declare(strict_types=1);
header('Cache-Control: private, no-store');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !in_array($_SERVER['HTTP_HOST']??'',['intranet-dev.prisma.cat','intranet-dev.prisma.cat:443'],true))
        throw new RuntimeException('CUR010_CALLBACK_ROUTE',403);
    require_once dirname(__DIR__).'/app/Cur010OwnerCallback.php';
    $raw=file_get_contents('php://input',false,null,0,Cur010RemoteProtocol::MAX_BODY+1);
    if (!is_string($raw)) throw new RuntimeException('CUR010_CALLBACK_BODY',422);
    echo json_encode(['ok'=>true,'result'=>Cur010OwnerCallback::run($raw,$_SERVER)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $status=in_array((int)$e->getCode(),[403,409,413,422,503],true)?(int)$e->getCode():503;
    http_response_code($status);error_log('CUR010_CALLBACK_FAIL http='.$status.' class='.get_class($e));
    echo json_encode(['ok'=>false,'code'=>'CUR010_CALLBACK_UNAVAILABLE']);
}
