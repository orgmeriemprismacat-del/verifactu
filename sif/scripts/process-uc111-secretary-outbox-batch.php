<?php
declare(strict_types=1);

/** Private UC111 consumer. Bounded due-notice batches; ambiguous SMTP is never retried. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

// A cron does not inherit PHP-FPM variables. Load private runtime before flags,
// without opening any database; config/sif.php later checks all DB boundaries.
try {
    (static function (): void { require dirname(__DIR__).'/config/load-runtime-secrets.php'; })();
} catch (Throwable) {
    echo json_encode(['ok'=>false,'status'=>'ERROR','reason'=>'UC111_RUNTIME_UNAVAILABLE']),PHP_EOL;
    exit(1);
}
if (getenv('SIF_ENV') !== 'production' && getenv('SIF_UC111_SECRETARY_SMTP_ENABLED') !== '1') {
    echo json_encode(['ok'=>false,'status'=>'DISABLED','reason'=>'UC111_SECRETARY_SMTP_DISABLED']),PHP_EOL;
    exit(1);
}

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseLegacyNoticePolicy;
use Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\NoviceSecretaryNotificationRecipient;
use Prisma\Sif\Service\NoviceSecretaryNotificationMessage;
use Prisma\Sif\Service\NoviceSecretaryPendingNotificationSelector;
use Prisma\Sif\Service\NoviceSecretarySmtpRecipientGuard;

$requested=strtolower(trim((string)($argv[1]??'')));
if (count($argv??[])>2 || ($requested!=='' && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$requested)!==1)) {
    fwrite(STDERR,"Invalid UC111 notification reference.\n");exit(1);
}
try {
    $config=require dirname(__DIR__).'/config/sif.php';
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env=$policy::environment($config);
    if (!$policy::mailReady('NOVICE')
        || ($env!=='production' && getenv('SIF_UC111_SECRETARY_SMTP_ENABLED')!=='1')
        || (getenv('SIF_ENV') === 'development' && strpbrk($qa,"\r\n\0")!==false)
        || (getenv('SIF_ENV') === 'development' && !CourseLegacyNoticePolicy::webRuntimeQaCompatible(getenv('WEB_DEV_SMTP_MODE'),getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),$qa))) {
        throw SifException::unavailable('UC111 secretary DEV QA policy unavailable.');
    }
    if ($env==='production') { $policy::assertTransitional($config); $policy::assertCronDatabases($config,true); }
    $db=ConnectionFactory::make($config);
    // Explicit single-UUID requests remain single; the no-argument cron drains
    // multiple committed, due notices with independent idempotent claims.
    $batchLimit=$requested===''?20:1;
    $batchStarted=microtime(true);
    $batchSelected=0;$batchSent=0;$batchStatus='IDLE';
    for($batchIndex=0;$batchIndex<$batchLimit
        && ($batchIndex===0 || microtime(true)-$batchStarted<45.0);++$batchIndex){
    $uuid=$requested!==''?$requested:NoviceSecretaryPendingNotificationSelector::next($db);
    if ($uuid==='') break;
    ++$batchSelected;
    $row=uc111LoadNotification($db,$uuid);
    if ($row['STATUS']!=='PENDING') {
        // A competing invocation could have claimed this row since SELECT.
        // Do not treat SENDING or FAILED as a successful delivered batch.
        $batchStatus=(string)$row['STATUS'];
        break;
    }
    $legacy=ConnectionFactory::makeCronWebReader($config);
    $profile=(new DiscountSecretaryLegacySmtpProfile())->resolve($legacy,(string)$config['env'],'NOVICE');
    $secretary=NoviceSecretaryNotificationRecipient::fromConfig($config);
    $message=NoviceSecretaryNotificationMessage::compose($db,$legacy,$row,$secretary,$profile);
    $email=$message['to'];
    // Validate transport dependencies and sender before claiming PENDING.
    $transport=new NotificationPhpMailerTransport($profile+[
        'env'=>(string)getenv('SIF_ENV'),'dev_test_recipient'=>$qa,'timeout_seconds'=>15,
    ]);
    $delivery=new NotificationOutboxDeliveryService(new UuidGenerator());
    $claim=$delivery->claim($db,$uuid,'SMTP');
    if (($claim['should_send']??false)!==true) {
        // A race or deferred row is not an invitation to resend or spin.
        $batchStatus=(string)($claim['status']??'REVIEW_REQUIRED');
        break;
    }
    $attempt=(string)$claim['uuid_delivery_attempt'];
    try {
        // Re-read WEB context and all payment conditions after the claim.
        $message=NoviceSecretaryNotificationMessage::compose($db,$legacy,$row,$secretary,$profile);
        $verified=(new NoviceSecretarySmtpRecipientGuard())->authorize($db,$uuid,$attempt,$message['to']);
        if (!hash_equals($email,$verified)) throw SifException::conflict('UC111 recipient changed across claim.');
    } catch (Throwable $error) {
        try { $delivery->complete($db,$uuid,$attempt,false,null,'UC111_MESSAGE_REVIEW'); } catch (Throwable) {}
        throw SifException::conflict('UC111 message requires review before SMTP.');
    }
    try {
        $provider=$transport->send($message,'UC111|'.$uuid);
    } catch (Throwable) {
        echo json_encode(['ok'=>false,'status'=>'SENDING',
            'reason'=>'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW',
            'selected'=>$batchSelected,'processed'=>$batchSent,
            'not_sent'=>$batchSelected-$batchSent]),PHP_EOL;
        exit(2);
    }
    $result=$delivery->complete($db,$uuid,$attempt,true,$provider!==''?$provider:null);
    if(($result['status']??null)!=='SENT') throw SifException::conflict('UC111 SMTP ACK not confirmed.');
    ++$batchSent;
    $batchStatus='SENT';
    }
    $batchOk=in_array($batchStatus,['IDLE','SENT','PENDING'],true);
    echo json_encode([
        'ok'=>$batchOk,
        'status'=>$batchSent>0 && $batchStatus==='IDLE'?'SENT':$batchStatus,
        'batch_limit'=>$batchLimit,'selected'=>$batchSelected,
        'processed'=>$batchSent,'not_sent'=>$batchSelected-$batchSent,
    ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    exit($batchOk?0:2);
} catch (Throwable $error) {
    error_log('UC111_SECRETARY_WORKER_FAILED '.$error::class);
    echo json_encode(['ok'=>false,'status'=>'ERROR','reason'=>'UC111_SECRETARY_WORKER_FAILED',
        'selected'=>$batchSelected??0,'processed'=>$batchSent??0,
        'not_sent'=>($batchSelected??0)-($batchSent??0)]),PHP_EOL;
    exit(1);
}

function uc111LoadNotification(PDO $db,string $uuid): array
{
    $q=$db->prepare('SELECT UUID_NOTIFICATION,STATUS,RECIPIENT_TYPE,RECIPIENT_HASH,TEMPLATE_CODE,
        TEMPLATE_VERSION,IDEMPOTENCY_KEY,CORRELATION_ID,PAYLOAD_JSON FROM notification_outbox WHERE UUID_NOTIFICATION=?');
    if ($q===false || !$q->execute([$uuid])) throw SifException::unavailable('UC111 notification unavailable.');
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);$row=$rows[0]??null;
    if (count($rows)!==1 || ($row['UUID_NOTIFICATION']??null)!==$uuid
        || ($row['TEMPLATE_VERSION']??null)!=='v1'
        || !in_array($row['RECIPIENT_TYPE']??null,['ALUMNE','SECRETARIA'],true)
        || preg_match('/^NOVICE_DECISION_(VALIDATED|REJECTED)_(ALUMNE|SECRETARIA)$/D',(string)($row['TEMPLATE_CODE']??''),$m)!==1
        || $m[2]!==$row['RECIPIENT_TYPE']
        || preg_match('/^[a-f0-9]{64}$/D',(string)($row['RECIPIENT_HASH']??''))!==1) {
        throw SifException::conflict('UC111 notification is malformed.');
    }
    return $row;
}

