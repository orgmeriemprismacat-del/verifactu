<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\{CancellationQaWorker,NotificationOutboxDeliveryService,NotificationPhpMailerTransport};

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
if ($argc!==3 || !in_array($argv[1],['--dry-run','--send-qa'],true)
    || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$argv[2])) exit(2);
try {
    require dirname(__DIR__).'/src/autoload.php';
    require dirname(__DIR__).'/config/load-runtime-secrets.php';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
        || getenv('INTRA_CANCELLATION_2008_QA')!=='1') exit(2);
    // Private checkout with both packages installed. No network template include.
    require dirname(__DIR__,2).'/intranet/app/EnrollmentCancellationRuntime.php';
    require dirname(__DIR__,2).'/intranet/app/IntranetCancellationQaMail.php';
    $db=ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') exit(2);
    $web=EnrollmentCancellationRuntime::webForCancellation();
    $transport=$argv[1]==='--send-qa'?new NotificationPhpMailerTransport([
        'env'=>'development','host'=>getenv('SIF_SMTP_HOST'),'port'=>getenv('SIF_SMTP_PORT')?:587,
        'username'=>getenv('SIF_SMTP_USERNAME'),'password'=>getenv('SIF_SMTP_PASSWORD'),
        'security'=>getenv('SIF_SMTP_ENCRYPTION')?:'tls','from_email'=>getenv('SIF_SMTP_FROM_EMAIL'),
        'from_name'=>getenv('SIF_SMTP_FROM_NAME')?:'PrisMa','dev_test_recipient'=>getenv('SIF_DEV_SMTP_TEST_RECIPIENT')
    ]):null;
    $worker=new CancellationQaWorker(new NotificationOutboxDeliveryService(new UuidGenerator()),
        static fn(array $row)=>IntranetCancellationQaMail::prepare($web,$row),$transport);
    $status=$worker->processOne($db,$argv[2]);
    echo $status.PHP_EOL;
    exit(in_array($status,['READY','SENT'],true)?0:1);
} catch (Throwable) { fwrite(STDERR,"REVIEW_REQUIRED\n"); exit(1); }
