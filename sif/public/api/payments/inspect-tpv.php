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
$stage='CONFIG';
$reference=bin2hex(random_bytes(8));
try {
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $stage='ENVIRONMENT';
    // Same qualified DEV scope as FAC-001; no release or write gate opened.
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
        || !in_array(strtolower((string)($_SERVER['HTTP_HOST']??'')),['pay-dev.prisma.cat','pay-dev.prisma.cat:443'],true))
        throw SifException::forbidden('TPV inspection is DEV only');
    $stage='INPUT';
    $raw=file_get_contents('php://input',false,null,0,2000001);
    if (!is_string($raw)||strlen($raw)>2000000) throw SifException::validation('Invalid request size');
    $stage='DATABASE';
    $db=ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
        throw SifException::unavailable('TPV inspection database mismatch');
    $stage='AUTH_CONFIG';
    $internal=$config['internal_api']??[];
    $authenticator=new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300));
    $stage='AUTH';
    $actor=$authenticator->authenticate($_SERVER,$raw,'POST','/api/payments/inspect-tpv.php');
    $stage='ROLE';
    $allowed=array_filter(array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[])));
    if (!$allowed || !array_intersect($allowed,$actor['roles']))
        throw SifException::forbidden('TPV inspection role is not authorized');
    $stage='INPUT';
    $payload=json_decode($raw,true);
    if (!is_array($payload)) throw SifException::validation('Invalid JSON');
    $rows=TpvMovementInspection::validate($payload);
    // Replay protection above has its own technical trace. All economic
    // queries below run in one consistent, read-only snapshot.
    $stage='SNAPSHOT';
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    if (!$db->beginTransaction()) throw SifException::unavailable('TPV snapshot unavailable');
    try {
        $stage='QUERY';
        $items=(new TpvMovementInspection())->inspect($db,$rows);
        $stage='SNAPSHOT';
        if (!$db->commit()) throw SifException::unavailable('TPV snapshot incomplete');
    } catch (\Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    JsonResponse::send(['ok'=>true,'status'=>'INSPECTED','mutation_performed'=>false,'items'=>$items]);
} catch (\Throwable $error) {
    $status=$error instanceof SifException ? (int)$error->getCode() : 503;
    if ($status<400 || $status>599) $status=503;
    $sqlState=$error instanceof \PDOException && preg_match('/^[A-Z0-9]{5}$/D',(string)$error->getCode())
        ? (string)$error->getCode() : '-';
    // Keep an authentication rejection separate from an unavailable replay journal.
    // No failure bypasses HMAC or the durable claim.
    $diagnosticStage=$stage;
    if ($stage==='AUTH' && ($error instanceof \PDOException || $status===503)) $diagnosticStage='AUTH_JOURNAL';
    elseif ($stage==='AUTH' && $status===409) $diagnosticStage='AUTH_REPLAY';
    if (in_array($stage,['QUERY','AUTH'],true) && in_array($sqlState,['42S02','42S22'],true))
        $diagnosticStage='SCHEMA';
    error_log('SIF_TPV_INSPECTION_FAIL ref='.$reference.' stage='.$stage.' diagnostic='.$diagnosticStage.' http='.$status
        .' class='.get_class($error).' sqlstate='.$sqlState);
    JsonResponse::send(['ok'=>false,'error'=>'TPV inspection unavailable',
        'diagnostic_code'=>'TPV_PAY_'.$diagnosticStage,'diagnostic_ref'=>$reference],$status);
}
