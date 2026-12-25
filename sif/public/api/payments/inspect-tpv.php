<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\TpvMovementInspection;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);
    return;
}
try {
    $config=require dirname(__DIR__,3).'/config/sif.php';
    // Same qualified DEV scope as FAC-001; no release or write gate opened.
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
        || ($_SERVER['HTTP_HOST']??null)!=='pay-dev.prisma.cat')
        throw SifException::forbidden('TPV inspection is DEV only');
    $raw=file_get_contents('php://input',false,null,0,2000001);
    if (!is_string($raw)||strlen($raw)>2000000) throw SifException::validation('Invalid request size');
    $db=ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
        throw SifException::unavailable('TPV inspection database mismatch');
    $internal=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/payments/inspect-tpv.php');
    $allowed=array_filter(array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[])));
    if (!$allowed || !array_intersect($allowed,$actor['roles']))
        throw SifException::forbidden('TPV inspection role is not authorized');
    $payload=json_decode($raw,true);
    if (!is_array($payload)) throw SifException::validation('Invalid JSON');
    $rows=TpvMovementInspection::validate($payload);
    // Replay protection above has its own technical trace. All economic
    // queries below run in one consistent, read-only snapshot.
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    if (!$db->beginTransaction()) throw SifException::unavailable('TPV snapshot unavailable');
    try {
        $items=(new TpvMovementInspection())->inspect($db,$rows);
        if (!$db->commit()) throw SifException::unavailable('TPV snapshot incomplete');
    } catch (\Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    JsonResponse::send(['ok'=>true,'status'=>'INSPECTED','mutation_performed'=>false,'items'=>$items]);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
