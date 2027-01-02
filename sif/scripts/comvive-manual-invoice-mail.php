<?php
declare(strict_types=1);

/** Private recurring manual invoice SMTP runner. Existing lane gates and
 * UC058 durable claims remain authoritative. No fiscal/PDF creation. */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    else fwrite(STDERR,"MANUAL_INVOICE_MAIL_CLI_NO_ARGS_ONLY\n");
    exit(1);
}
$root=dirname(__DIR__);
$role='MANUAL_INVOICE_SMTP_QA';
$recorder=null;$armed=false;$lock=null;$stage='MANUAL_SMTP_BOOTSTRAP_FAILED';
try {
    require_once $root.'/src/Service/PostPaymentCronResultRecorder.php';
    $recorder=\Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $stage='MANUAL_SMTP_RUNTIME_CONFIG_FAILED';
    $config=require $root.'/config/sif.php';
    require_once $root.'/src/autoload.php';
    $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $diagnostic=\Prisma\Sif\Service\ManualInvoiceMailCronReport::class;
    $stage='MANUAL_SMTP_ENVIRONMENT_MISMATCH';
    $env=$policy::environment($config);
    $stage='MANUAL_SMTP_LOCK_UNAVAILABLE';
    $lock=$diagnostic::acquire($root);
    if($lock===null){
        // Keep the active run's STARTED/report undisturbed.
        fwrite(STDERR,"MANUAL_SMTP_ALREADY_RUNNING\n");
        exit(0);
    }
    $stage='MANUAL_SMTP_POLICY_CHECK_FAILED';
    $blocker=$policy::manualMailBlockReason();
    if ($blocker!==null) {
        $recorder::blocked($root,$role,$blocker);
        fwrite(STDERR,$blocker.PHP_EOL);
        exit($blocker==='MANUAL_SMTP_QA_NOT_READY'?1:0);
    }
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if ($env!=='development') {
        $stage='MANUAL_SMTP_TRANSITIONAL_REQUIRED';
        $policy::assertTransitional($config);
    }
    // Probe the ACTUAL connections used by the worker, including DEV.
    // Before any outbox claim or SMTP object construction.
    $stage='MANUAL_SMTP_SIF_CONNECTION_FAILED';
    $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $stage='MANUAL_SMTP_WEB_CONNECTION_FAILED';
    $factory=\Prisma\Sif\Database\ConnectionFactory::class;
    $linkWeb=null;$directUc004Collection=null;
    if($env==='development' && $policy::runtimeTransitional()){
        try {
            $web=$factory::makeManualMailWebReader($config);
        } catch (\Throwable $e) {
            $stage=match($e->getMessage()){
                'MANUAL_SMTP_WEB_READER_CONTEXT','MANUAL_SMTP_WEB_READER_CONFIG',
                'MANUAL_SMTP_WEB_DATABASE_MISMATCH','MANUAL_SMTP_WEB_READ_ONLY_FAILED'=>$e->getMessage(),
                default=>$stage,
            };
            throw $e;
        }
        // Only a verified pending invoice invitation needs the original
        // operational connection. Do not waive its grant/fence checks.
        $linkWeb=static function()use($factory,$config,$sif,$policy):\PDO{
            static $connection=null;
            if($connection===null){
                try {
                    $candidate=$factory::makeLegacy($config);
                    $policy::assertConnectedDatabases($sif,$candidate);
                    $connection=$candidate;
                }catch(\Throwable){
                    error_log('MANUAL_SMTP_LINK_WEB_UNAVAILABLE');
                    throw \Prisma\Sif\Exception\SifException::unavailable('MANUAL_SMTP_LINK_WEB_UNAVAILABLE');
                }
            }
            return $connection;
        };
        // Created only after the direct primary notice and immutable audit
        // are verified. No shared-owner override on the ordinary mail reader.
        $directUc004Collection=static fn():array=>$factory::makeUc004MailCollectionSessions($config);
    }else{
        $web=$factory::makeCronWebReader($config);
    }
    $stage='MANUAL_SMTP_DATABASE_MISMATCH';
    $policy::assertConnectedDatabases($sif,$web);
    $stage='MANUAL_SMTP_DOCUMENT_ROOT_INVALID';
    $documentRoot=(string)($config['documents']['root']??'');
    $diagnostic::assertDocumentRoot($documentRoot,$root);
    $stage='MANUAL_SMTP_PROFILE_FAILED';
    try {
        $smtp=(new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
            ->resolve($web,$env,false,false,false,'MANUAL');
    }catch(\Throwable $e){
        // Translate only exact code-owned messages; never print exception text.
        $stage=match($e->getMessage()){
            'Legacy course SMTP profile missing or overlapping'=>'MANUAL_SMTP_PROFILE_MISSING_OR_MULTIPLE',
            'Legacy course SMTP profile malformed'=>'MANUAL_SMTP_PROFILE_FORMAT_INVALID',
            'Legacy course SMTP profile credentials invalid'=>'MANUAL_SMTP_PROFILE_FIELDS_INVALID',
            'Legacy course SMTP profile cannot be read'=>'MANUAL_SMTP_PROFILE_QUERY_FAILED',
            'Legacy course SMTP WEB database target invalid'=>'MANUAL_SMTP_WEB_DATABASE_MISMATCH',
            default=>$stage,
        };
        throw $e;
    }
    $smtp['env']=$env;
    $smtp['dev_test_recipient']=$qa;
    $stage='MANUAL_SMTP_TRANSPORT_CONFIG_INVALID';
    $transportClass=\Prisma\Sif\Service\NotificationPhpMailerTransport::class;
    if(!$transportClass::smtpConfigurationValid($smtp))throw new \RuntimeException('Invalid manual SMTP profile');
    $stage='MANUAL_SMTP_PHPMAILER_UNAVAILABLE';
    foreach(['Exception.php','SMTP.php','PHPMailer.php'] as $file){
        if(!is_readable($root.'/vendor/phpmailer/src/'.$file))throw new \RuntimeException('Private SMTP library unavailable');
    }
    $stage='MANUAL_SMTP_TLS_UNAVAILABLE';
    if(!in_array('tls',stream_get_transports(),true))throw new \RuntimeException('TLS unavailable');
    $stage='MANUAL_SMTP_TRANSPORT_SETUP_FAILED';
    $transport=new $transportClass($smtp);
    $stage='MANUAL_SMTP_PRIVATE_REPORT_FAILED';
    if (!$recorder::arm($root,$role))throw new \RuntimeException('Manual mail private report failed');
    $armed=true;
    $stage='MANUAL_SMTP_WORKER_SETUP_FAILED';
    $workerClass=\Prisma\Sif\Service\PrivatePaymentNotificationWorker::class;
    $worker=new $workerClass(
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(new \Prisma\Sif\Domain\UuidGenerator()),
        new \Prisma\Sif\Service\NotificationMailComposer($linkWeb,$directUc004Collection),
        $transport,$workerClass::MANUAL_INVOICE_CODES
    );
    $stage='MANUAL_SMTP_WORKER_FAILED';
    $results=$worker->runBatch($sif,$web,$documentRoot,20,true);
    $stage='MANUAL_SMTP_BACKLOG_FAILED';
    $codes=$workerClass::MANUAL_INVOICE_CODES;
    $rows=$diagnostic::readBacklog($sif,$codes);
    $summary=$diagnostic::summarize($results,$rows,$codes,$workerClass::manualInvoiceEligibleCodes());
    echo json_encode($summary,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    exit($summary['ok']?0:1);
} catch(\Throwable) {
    // Code-owned stages only: no exception strings, SMTP responses, addresses,
    // paths or credentials in cron output/private report.
    if (!$armed&&$recorder!==null)$recorder::blocked($root,$role,$stage);
    if ($armed)echo json_encode(['ok'=>false,'status'=>'BATCH_REVIEW','error_stage'=>$stage,'reason'=>$stage],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    fwrite(STDERR,$stage.PHP_EOL);
    exit(1);
}
