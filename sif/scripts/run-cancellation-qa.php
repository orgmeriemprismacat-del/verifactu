<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\{CancellationQaWorker,NotificationOutboxDeliveryService,NotificationPhpMailerTransport};

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
if ($argc!==3 || !in_array($argv[1],['--dry-run','--send-qa','--dry-run-pending','--send-qa-pending'],true)) exit(2);
$batch=in_array($argv[1],['--dry-run-pending','--send-qa-pending'],true);
$send=in_array($argv[1],['--send-qa','--send-qa-pending'],true);
if ($batch ? !preg_match('/^(?:[1-9]|[1-4][0-9]|50)$/D',$argv[2])
    : !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$argv[2])) exit(2);
try {
    require dirname(__DIR__).'/src/autoload.php';
    require dirname(__DIR__).'/config/load-runtime-secrets.php';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development') exit(2);
    // Private PAY INI imports SIF_* only. Permit explicit local aliases for
    // this runner; never override a conflicting legacy process setting.
    foreach (['SIF_CANCELLATION_2008_QA_ENABLED'=>'INTRA_CANCELLATION_2008_QA',
        'SIF_CANCELLATION_2008_QA_SMTP_ENABLED'=>'INTRA_CANCELLATION_2008_QA_SMTP',
        'SIF_CANCELLATION_2008_QA_PAID_ENABLED'=>'INTRA_CANCELLATION_2008_PAID'] as $source=>$target) {
        $value=getenv($source);
        if ($value===false) continue;
        if (!in_array($value,['0','1'],true) || (getenv($target)!==false && getenv($target)!==$value)) exit(2);
        putenv($target.'='.$value);
    }
    if (getenv('INTRA_CANCELLATION_2008_QA')!=='1'
        || (getenv('INTRA_CANCELLATION_2008_PAID')==='1' && getenv('SIF_CANCELLATION_2008_PAID')!=='1')) exit(2);
    // Private checkout with both packages installed. No network template include.
    require dirname(__DIR__,2).'/intranet/app/IntranetCancellationQaMail.php';
    $db=ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') exit(2);
    // Composition reads only; don't require or use the academic WEB writer.
    $web=ConnectionFactory::makeLegacy($config);
    if ($web===$db || $web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
        || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') exit(2);
    $transport=$send?new NotificationPhpMailerTransport([
        'env'=>'development','host'=>getenv('SIF_SMTP_HOST'),'port'=>getenv('SIF_SMTP_PORT')?:587,
        'username'=>getenv('SIF_SMTP_USERNAME'),'password'=>getenv('SIF_SMTP_PASSWORD'),
        'security'=>getenv('SIF_SMTP_ENCRYPTION')?:'tls','from_email'=>getenv('SIF_SMTP_FROM_EMAIL'),
        'from_name'=>getenv('SIF_SMTP_FROM_NAME')?:'PrisMa','dev_test_recipient'=>getenv('SIF_DEV_SMTP_TEST_RECIPIENT')
    ]):null;
    $worker=new CancellationQaWorker(new NotificationOutboxDeliveryService(new UuidGenerator()),
        static fn(array $row)=>IntranetCancellationQaMail::prepare($web,$row,$db),$transport);
    if ($batch) {
        $summary=$worker->processPending($db,(int)$argv[2]);
        echo json_encode($summary,JSON_THROW_ON_ERROR).PHP_EOL;
        exit(array_diff(array_keys($summary['counts']),['READY','SENT','NOT_DUE'])===[]?0:1);
    }
    $status=$worker->processOne($db,$argv[2]);
    echo $status.PHP_EOL;
    exit(in_array($status,['READY','SENT'],true)?0:1);
} catch (Throwable) { fwrite(STDERR,"REVIEW_REQUIRED\n"); exit(1); }
