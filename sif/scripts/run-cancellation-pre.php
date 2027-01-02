<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\{CancellationQaWorker,CourseLegacyNoticePolicy,NotificationOutboxDeliveryService,
    TransitionalBusinessRuntime,TransitionalCronEnvironment,WorkerSmtpProfile};

// Private PRE only. No default delivery and no arbitrary address, message or request input.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
if ($argc!==3 || !in_array($argv[1],['--dry-run-pending','--send-pre-pending'],true)
    || !preg_match('/^(?:[1-9]|[1-4][0-9]|50)$/D',$argv[2])) exit(2);
$send=$argv[1]==='--send-pre-pending';
try {
    require dirname(__DIR__).'/src/autoload.php';
    require dirname(__DIR__).'/config/load-runtime-secrets.php';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (TransitionalCronEnvironment::environment($config)!=='preproduction'
        || !TransitionalBusinessRuntime::individualCancellation()) exit(2);
    TransitionalCronEnvironment::assertTransitional($config);
    if ($send && (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'
        || !CourseLegacyNoticePolicy::smtpRecipientPolicyReady())) exit(2);
    require dirname(__DIR__,2).'/intranet/app/IntranetCancellationQaMail.php';
    $db=ConnectionFactory::make($config);
    $web=ConnectionFactory::makeLegacy($config);
    TransitionalCronEnvironment::assertConnectedDatabases($db,$web);
    $worker=new CancellationQaWorker(new NotificationOutboxDeliveryService(new UuidGenerator()),
        static fn(array $row)=>IntranetCancellationQaMail::preparePre($web,$row,$db),
        $send?WorkerSmtpProfile::transport($config,'CANCELLATION',$web):null,true);
    $result=$worker->processPending($db,(int)$argv[2]);
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    exit(array_diff(array_keys($result['counts']),['READY','SENT','NOT_DUE'])===[]?0:1);
} catch (Throwable) {fwrite(STDERR,"REVIEW_REQUIRED\n");exit(1);}
