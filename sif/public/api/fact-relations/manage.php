<?php
declare(strict_types=1);
require dirname(__DIR__,3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\PdoFactRelationMaintenanceStore;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\FactRelationMaintenanceService;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        throw new RuntimeException('UC044_POST_REQUIRED',405);
    }
    require dirname(__DIR__,3) . '/config/load-runtime-secrets.php';
    if (getenv('SIF_UC044_ENABLED')!=='1') throw SifException::unavailable('UC044_DISABLED');
    if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE']??'')),'application/json')) {
        throw new RuntimeException('UC044_JSON_REQUIRED',415);
    }
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (!is_string($raw) || strlen($raw)>16384) throw SifException::validation('UC044_BODY_INVALID');
    try { $payload=json_decode($raw,true,32,JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw SifException::validation('UC044_BODY_INVALID'); }
    if (!is_array($payload) || array_is_list($payload)) throw SifException::validation('UC044_BODY_INVALID');
    $config=require dirname(__DIR__,3) . '/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $auth=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($sif,new InternalApiRequestRepository(),
        (string)($auth['key_id']??''),(string)($auth['secret']??''),
        (int)($auth['max_clock_skew_seconds']??300)))->authenticate(
            $_SERVER,$raw,'POST','/api/fact-relations/manage.php');
    $roles=static fn(string $name): array => array_values(array_filter(array_map(
        static fn(string $r): string => strtoupper(trim($r)),explode(',',getenv($name)?:''))));
    $read=$roles('SIF_UC044_READ_ROLES');$write=$roles('SIF_UC044_WRITE_ROLES');
    $allowed=($payload['action']??'')==='confirm'?$write:array_merge($read,$write);
    if (array_intersect($actor['roles'],$allowed)===[]) throw SifException::forbidden('UC044_ROLE_DENIED');
    $dsn=getenv('SIF_UC044_WEB_DSN')?:'';
    $user=getenv('SIF_UC044_WEB_USER')?:'';
    $password=getenv('SIF_UC044_WEB_PASSWORD')?:'';
    if (!str_starts_with($dsn,'mysql:') || $user==='' || $password==='') {
        throw SifException::unavailable('UC044_WEB_ACCOUNT_REQUIRED');
    }
    // Apply the existing per-environment/per-database credential decision to
    // this dedicated WEB account too; do not bypass the shared boundary.
    $credentialScope=$config;
    $credentialScope['legacy_db']=['dsn'=>$dsn,'user'=>$user,'password'=>$password];
    SifDatabaseCredentialBoundary::assertSafe($credentialScope);
    $web=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $service=new FactRelationMaintenanceService(new PdoFactRelationMaintenanceStore(
        $sif,$web,(string)$config['env']),$read,$write);
    $result=$service->handle($actor,$payload);
    JsonResponse::send($result,($result['ok']??false)?200:409);
} catch (Throwable $error) {
    $code=$error->getCode();
    $status=is_int($code) && $code>=400 && $code<=599?$code:503;
    // Never return PDO/configuration details. Same idempotency key recovers an ambiguous result.
    $safe=$error instanceof SifException && preg_match('/^UC044_[A-Z0-9_]+$/D',$error->getMessage())===1
        ? $error->getMessage() : 'UC044_UNAVAILABLE';
    JsonResponse::send(['ok'=>false,'reason_code'=>$safe,'retry_same_command'=>$status>=500,
        'fiscal_mutation_authorized'=>false,'payment_authorized'=>false],$status);
}
