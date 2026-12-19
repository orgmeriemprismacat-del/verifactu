<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidInvitation;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);return;
}
try {
    $root=dirname(__DIR__,3);$config=require $root.'/config/sif.php';
    if (getenv('SIF_ENV')!=='development'||getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')!=='1') {
        JsonResponse::send(['ok'=>false,'error'=>'Not available'],404);return;
    }
    $raw=file_get_contents('php://input',false,null,0,131073);
    if (!is_string($raw)||strlen($raw)>131072) throw new DomainException('Invalid input');
    $auth=ConnectionFactory::make($config);$internal=$config['internal_api']??[];
    if ($auth->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new LogicException('DEV required');
    $actor=(new InternalApiAuthenticator($auth,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/course-changes/transitional-unpaid-invitation.php');
    $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['course_change']['write_roles']??[]));
    if ($allowed===[]||array_intersect($actor['roles']??[],$allowed)===[]) {
        JsonResponse::send(['ok'=>false,'error'=>'Forbidden'],403);return;
    }
    $p=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($p)||count($p)!==6||!is_int($p['origin']??null)||$p['origin']<1||$p['origin']>2147483647
        ||!is_string($p['operation_key']??null)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$p['operation_key'])
        ||!is_string($p['input_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['input_hash'])
        ||!is_array($p['payment']??null)||!is_array($p['approval']??null)||!is_string($p['command_connection']??null))
        throw new DomainException('Invalid original request identity');
    $webConfig=['db'=>['dsn'=>getenv('SIF_UC071_WEB_WRITE_DSN'),'user'=>getenv('SIF_UC071_WEB_WRITE_USER'),
        'password'=>getenv('SIF_UC071_WEB_WRITE_PASSWORD')]];
    foreach ($webConfig['db'] as $value)
        if (!is_string($value)||$value==='') throw new LogicException('Dedicated WEB DEV connection unavailable');
    $url=TransitionalCourseChangeUnpaidInvitation::resolve(ConnectionFactory::make($config),ConnectionFactory::make($webConfig),
        $p,$actor['actor_id'],$config);
    // Private signed server-to-server response, never returned to the modal.
    JsonResponse::send(['ok'=>true,'status'=>'INVITATION_VERIFIED','url'=>$url],200);
} catch (Throwable $e) {
    error_log('TRANSITIONAL_COURSE_CHANGE_UNPAID_INVITATION '.get_class($e));
    JsonResponse::send(['ok'=>false,'status'=>'REVIEW'],409);
}
