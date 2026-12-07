<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/bootstrap.php';
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Service\IncidentCommandReceipt;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\IncidentActionRepository;
$input=json_decode(base64_decode($argv[1]??'',true)?:'',true,512,JSON_THROW_ON_ERROR);
$gate=$input['gate']??null;
if (is_string($gate)) {
    $deadline=microtime(true)+10;
    while (!is_file($gate) && microtime(true)<$deadline) usleep(10000);
    if (!is_file($gate)) throw new RuntimeException('Worker start gate timeout');
}
$db=TestDatabase::connect();
$receipt=new IncidentCommandReceipt($db,['SIF_ADMIN']);
$actor=$input['actor']; $command=$input['command'];
try {
    if ($input['mode']==='prepare') $result=$receipt->prepare($actor,$command);
    elseif ($input['mode']==='cancel') $result=$receipt->cancel($actor,$command['command_id'],'USER_NOT_SENT');
    elseif ($input['mode']==='crash') {
        $ticket=$receipt->beginAttempt($actor,$command['action'],$command['incident_id']??null,$command);
        $db->beginTransaction();
        $receipt->claim($db,$ticket);
        exit(7); // Real process exit: MySQL must roll back the uncommitted claim.
    } else {
        $service=new IncidentLifecycleService($db,new TransactionRunner($db),new IncidentRepository(),new IncidentActionRepository(),['AUDITOR_FISCAL'],['SIF_ADMIN'],null,$receipt);
        $result=$service->open($actor,$command);
    }
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['ok'=>false,'status'=>(int)$e->getCode(),'error'=>$e->getMessage()],JSON_THROW_ON_ERROR);
}
