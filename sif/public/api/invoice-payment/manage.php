<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InvoicePaymentLinkRuntime;
use Prisma\Sif\Service\InvoicePaymentLinkService;
use Prisma\Sif\Service\TransitionalBusinessRuntime;
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){JsonResponse::send(['ok'=>false],405);return;}
    $cfg=require dirname(__DIR__,3).'/config/sif.php';
    if(!InvoicePaymentLinkRuntime::enabled()||!TransitionalBusinessRuntime::payRequest($_SERVER))throw SifException::unavailable('Invoice payment link disabled');
    $db=ConnectionFactory::make($cfg);TransitionalBusinessRuntime::assertDatabase($db,'sif');
    $raw=file_get_contents('php://input',false,null,0,8193);
    if(!is_string($raw)||strlen($raw)>8192)throw SifException::validation('Invalid request body');
    $internal=$cfg['internal_api']??[];
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),(string)($internal['key_id']??''),(string)($internal['secret']??''),(int)($internal['max_clock_skew_seconds']??300)))->authenticate($_SERVER,$raw,'POST','/api/invoice-payment/manage.php');
    // Independently verify the same current INTRA edit ACL used by the UI.
    $intra=ConnectionFactory::makeLegacyIntranet($cfg);TransitionalBusinessRuntime::assertDatabase($intra,'intranet');
    $actual=InvoicePaymentLinkService::one($intra,'SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ?',[$actor['actor_id']??'']);
    $acl=InvoicePaymentLinkService::one($intra,'SELECT ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY ?',['/alumnes/factura/']);
    $roles=array_map('strval',$actor['roles']??[]);
    $normalize=static fn(string $roles):array=>array_map(static fn($v)=>strtoupper(trim($v)),explode('|',$roles));
    if(!$actual||!$acl||$roles===[]||array_diff($roles,$normalize((string)$actual['ROLS']))||!array_intersect($roles,$normalize((string)$acl['ROLS_VISUALITZAR']))||!array_intersect($roles,$normalize((string)$acl['ROLS_EDITAR'])))throw SifException::forbidden('Invoice edit permission required');
    $p=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($p)||!is_string($p['uuid_factura']??null)||!is_string($p['action']??null)||!is_int($p['version']??null))throw SifException::validation('Invalid invoice link request');
    $web=ConnectionFactory::makeLegacy($cfg);
    $service=new InvoicePaymentLinkService();
    $result=$service->manage($db,$web,$p['uuid_factura'],$p['action'],$p['version'],(string)$actor['actor_id'],is_string($p['command']??null)?$p['command']:null);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(Throwable $e){JsonResponse::fromThrowable($e);}
