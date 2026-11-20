<?php
declare(strict_types=1);

/**
 * DEV-only, no-args Comvive manual invoice mail runner.
 * Reuses canonical UC058 outbox/claim/worker; exact manual F1 scope only.
 * No web entrypoint, no money, invoice or PDF creation.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    else fwrite(STDERR,"MANUAL_INVOICE_MAIL_CLI_NO_ARGS_ONLY\n");
    exit(1);
}
$root=dirname(__DIR__);
$recorder=null;$armed=false;
try {
    require_once $root.'/src/Service/PostPaymentCronResultRecorder.php';
    $recorder=\Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $config=require $root.'/config/sif.php';
    if (($config['env']??null)!=='development'
        || getenv('SIF_ENV')!=='development') {
        throw new \RuntimeException('MANUAL_INVOICE_DEV_ONLY');
    }
    if (getenv('SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED')!=='1') {
        $recorder::blocked($root,'MANUAL_INVOICE_SMTP_QA','MANUAL_SMTP_DEV_DISABLED');
        exit(0);
    }
    require_once $root.'/src/autoload.php';
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'
        || !\Prisma\Sif\Service\CourseLegacyNoticePolicy::smtpRecipientPolicyReady()
        || !filter_var($qa,FILTER_VALIDATE_EMAIL)
        || strpbrk($qa,"\r\n\0")!==false) {
        $recorder::blocked($root,'MANUAL_INVOICE_SMTP_QA','MANUAL_SMTP_QA_NOT_READY');
        exit(1);
    }
    $web=\Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
    $smtp=(new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
        ->resolve($web,'development');
    $smtp['env']='development';
    $smtp['dev_test_recipient']=$qa;
    $transport=new \Prisma\Sif\Service\NotificationPhpMailerTransport($smtp);
    if (!$recorder::arm($root,'MANUAL_INVOICE_SMTP_QA')) {
        throw new \RuntimeException('Manual mail private report failed');
    }
    $armed=true;
    $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $worker=new \Prisma\Sif\Service\PrivatePaymentNotificationWorker(
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationMailComposer(),
        $transport,
        \Prisma\Sif\Service\PrivatePaymentNotificationWorker::MANUAL_INVOICE_CODES
    );
    $results=$worker->runBatch(
        $sif,$web,(string)($config['documents']['root']??''),20,true
    );
    $sent=0;$waiting=0;$review=0;
    foreach($results as $result) {
        $state=(string)($result['status']??'');
        if ($state==='SENT' && ($result['sent']??null)===true) ++$sent;
        elseif (in_array($state,['WAIT_DOCUMENT','NOT_DUE','WAIT_AEAT'],true)) ++$waiting;
        else ++$review;
    }
    // Report also deferred/ambiguous backlog even if this batch saw no rows.
    $codes=\Prisma\Sif\Service\PrivatePaymentNotificationWorker::MANUAL_INVOICE_CODES;
    $sqlCodes=implode(', ',array_map(static fn(string $c):string=>"'".$c."'",$codes));
    $q=$sif->prepare("SELECT STATUS,COUNT(*) AS TOTAL,
                   SUM(CASE WHEN STATUS='PENDING' AND NEXT_ATTEMPT_AT>? THEN 1 ELSE 0 END) AS DEFERRED
              FROM notification_outbox
             WHERE TEMPLATE_CODE IN (".$sqlCodes.")
               AND STATUS IN ('PENDING','SENDING','FAILED')
             GROUP BY STATUS");
    $now=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))
        ->format('Y-m-d H:i:s.u');
    if (!$q instanceof \PDOStatement || !$q->execute([$now])) {
        throw new \RuntimeException('Manual invoice outbox backlog query failed');
    }
    $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
    if (!is_array($rows) || !in_array($q->errorCode(),['00000','02000'],true)) {
        throw new \RuntimeException('Manual outbox backlog unreadable');
    }
    $pending=0;$deferred=0;$inflight=0;$failedExisting=0;
    foreach($rows as $row) {
        $n=(int)($row['TOTAL']??-1);
        if ($n<0) throw new \RuntimeException('Manual mail backlog malformed');
        switch($row['STATUS']??'') {
            case 'PENDING':
                $pending+=$n;$deferred+=(int)($row['DEFERRED']??0);break;
            case 'SENDING':$inflight+=$n;break;
            case 'FAILED':$failedExisting+=$n;break;
        }
    }
    $review+=$inflight+$failedExisting;
    $status=$review>0?'BATCH_REVIEW':($pending>0 && $sent===0?'BATCH_DEFERRED':'BATCH_COMPLETED');
    echo json_encode([
        'ok'=>$review===0,'status'=>$status,'selected'=>count($results),
        'processed'=>$sent,'failed'=>$review,'not_sent'=>$waiting,
        'pending'=>$pending,'deferred'=>$deferred,
        'inflight'=>$inflight,'failed_existing'=>$failedExisting,
    ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    exit($review===0?0:1);
} catch(\Throwable) {
    if (!$armed && $recorder!==null) {
        $recorder::blocked($root,'MANUAL_INVOICE_SMTP_QA','MANUAL_SMTP_SETUP_FAILED');
    }
    if ($armed) {
        echo json_encode([
            'ok'=>false,'status'=>'BATCH_REVIEW','error_stage'=>'MANUAL_INVOICE_MAIL_WORKER',
        ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    }
    fwrite(STDERR,"MANUAL_INVOICE_SMTP_BLOCKED_OR_FAILED\n");
    exit(1);
}
