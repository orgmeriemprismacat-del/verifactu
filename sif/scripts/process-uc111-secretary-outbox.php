<?php
declare(strict_types=1);

/** Private UC111 consumer. One notice per run; ambiguous SMTP is never retried. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

// A cron does not inherit PHP-FPM variables. Load private runtime before flags,
// without opening any database; config/sif.php later checks all DB boundaries.
try {
    (static function (): void { require dirname(__DIR__).'/config/load-runtime-secrets.php'; })();
} catch (Throwable) {
    echo json_encode(['ok'=>false,'status'=>'ERROR','reason'=>'UC111_RUNTIME_UNAVAILABLE']),PHP_EOL;
    exit(1);
}
if (getenv('SIF_UC111_SECRETARY_SMTP_ENABLED') !== '1') {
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
    if (!in_array(($config['env']??null), ['development', 'preproduction'], true) || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1' || !\Prisma\Sif\Service\CourseLegacyNoticePolicy::smtpRecipientPolicyReady()
        || (getenv('SIF_ENV') === 'development' && strpbrk($qa,"\r\n\0")!==false)
        || (getenv('SIF_ENV') === 'development' && !CourseLegacyNoticePolicy::webRuntimeQaCompatible(getenv('WEB_DEV_SMTP_MODE'),getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),$qa))) {
        throw SifException::unavailable('UC111 secretary DEV QA policy unavailable.');
    }
    $db=ConnectionFactory::make($config);
    $uuid=$requested!==''?$requested:NoviceSecretaryPendingNotificationSelector::next($db);
    if ($uuid==='') { echo json_encode(['ok'=>true,'status'=>'IDLE']),PHP_EOL;exit(0); }
    $row=uc111LoadNotification($db,$uuid);
    if ($row['STATUS']!=='PENDING') {
        echo json_encode(['ok'=>true,'status'=>$row['STATUS'],'reason'=>'TERMINAL_OR_AMBIGUOUS_REQUIRES_REVIEW','uuid_notification'=>$uuid]),PHP_EOL;
        exit(0);
    }
    $legacy=ConnectionFactory::makeLegacy($config);
    $profile=(new DiscountSecretaryLegacySmtpProfile())->resolve($legacy,(string)$config['env']);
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
        echo json_encode(['ok'=>true,'status'=>$claim['status']??'UNKNOWN','reason'=>$claim['reason']??'','uuid_notification'=>$uuid]),PHP_EOL;
        exit(0);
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
        echo json_encode(['ok'=>false,'status'=>'SENDING','reason'=>'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW','uuid_notification'=>$uuid]),PHP_EOL;
        exit(2);
    }
    $result=$delivery->complete($db,$uuid,$attempt,true,$provider!==''?$provider:null);
    echo json_encode(['ok'=>true,'status'=>$result['status'],'uuid_notification'=>$uuid]),PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    error_log('UC111_SECRETARY_WORKER_FAILED '.$error::class);
    echo json_encode(['ok'=>false,'status'=>'ERROR','reason'=>'UC111_SECRETARY_WORKER_FAILED']),PHP_EOL;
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

