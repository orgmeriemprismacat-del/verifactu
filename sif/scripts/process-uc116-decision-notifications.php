<?php
declare(strict_types=1);

// UC116 decision notices: dry-run by default; --send only to a DEV QA inbox.
if (PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\DiscountEvidenceDecisionNotificationSource;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use PHPMailer\PHPMailer\PHPMailer;

$send=in_array('--send',$argv,true);
$uuid='';
foreach(array_slice($argv,1) as $arg){
    if(str_starts_with($arg,'--uuid='))$uuid=substr($arg,7);
    elseif(!in_array($arg,['--send','--dry-run'],true)){
        fwrite(STDERR,"Usage: process-uc116-decision-notifications.php [--dry-run|--send] [--uuid=UUID]\n");
        exit(64);
    }
}
if($send && in_array('--dry-run',$argv,true)){
    fwrite(STDERR,"Choose --send OR --dry-run.\n");
    exit(64);
}
if($uuid!=='' && !preg_match('/^[a-f0-9-]{36}$/Di',$uuid)){
    fwrite(STDERR,"Invalid notice identifier.\n");
    exit(64);
}
try {
    if(getenv('SIF_ENV')!=='development'){
        throw new RuntimeException('UC116_NOTICE_DELIVERY_NOT_DEV');
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $web=ConnectionFactory::makeLegacy($config); // Read-only.
    if((string)$sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
        ||(string)$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'){
        throw new RuntimeException('UC116_NOTICE_DATABASE_BOUNDARY_WRONG');
    }
    if($uuid===''){
        $query=$sif->query("SELECT UUID_NOTIFICATION FROM notification_outbox "
            ."WHERE STATUS='PENDING' AND TEMPLATE_CODE IN "
            ."('UC116_DECISION_APPROVED_ALUMNE','UC116_DECISION_REJECTED_ALUMNE') "
            ."AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT<=CURRENT_TIMESTAMP(6)) "
            ."ORDER BY CREATED_AT,ID LIMIT 1");
        $uuid=(string)($query->fetchColumn()?:'');
    }
    if($uuid===''){
        echo '{"ok":true,"status":"IDLE"}',PHP_EOL;
        exit(0);
    }
    $source=new DiscountEvidenceDecisionNotificationSource();
    $original=$source->load($sif,$web,$uuid);
    if(!$send){
        echo json_encode(['ok'=>true,'status'=>'PENDING','send'=>false,
            'source_verified'=>true,'template_code'=>$original['notice']['TEMPLATE_CODE']],
            JSON_THROW_ON_ERROR),PHP_EOL;
        exit(0);
    }
    if(getenv('SIF_UC116_NOTICE_SMTP_DEV_ENABLED')!=='1'){
        throw new RuntimeException('UC116_DEV_SMTP_NOT_ENABLED');
    }
    $recipient=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if(filter_var($recipient,FILTER_VALIDATE_EMAIL)===false
        ||strpbrk($recipient,"\r\n")!==false){
        throw new RuntimeException('UC116_SMTP_QA_INBOX_MISSING');
    }
    $dir=dirname(__DIR__).'/vendor/phpmailer/src';
    foreach(['Exception.php','PHPMailer.php','SMTP.php'] as $name){
        if(!is_file($dir.'/'.$name))throw new RuntimeException('UC116_SMTP_PACKAGE_MISSING');
        require_once $dir.'/'.$name;
    }
    $host=trim((string)getenv('SIF_SMTP_HOST'));
    $port=(int)(getenv('SIF_SMTP_PORT')?:587);
    $user=trim((string)getenv('SIF_SMTP_USERNAME'));
    $secret=(string)getenv('SIF_SMTP_PASSWORD');
    $sender=trim((string)getenv('SIF_SMTP_FROM_EMAIL'));
    if($host===''||$port<1||$port>65535||$user===''||$secret===''
        ||filter_var($sender,FILTER_VALIDATE_EMAIL)===false){
        throw new RuntimeException('UC116_SMTP_CONFIG_MISSING');
    }
    $mailer=new PHPMailer(true);
    $mailer->CharSet='UTF-8';
    $mailer->isSMTP();
    $mailer->Host=$host;$mailer->Port=$port;$mailer->SMTPAuth=true;
    $mailer->Username=$user;$mailer->Password=$secret;
    $mailer->SMTPSecure=trim((string)(getenv('SIF_SMTP_ENCRYPTION')?:'tls'));
    $mailer->Timeout=15;
    $mailer->setFrom($sender,(string)(getenv('SIF_SMTP_FROM_NAME')?:'Secretaria PrisMa'));
    $mailer->addAddress($recipient,'QA PrisMa');
    $approved=$original['decision']==='APPROVED';
    $mailer->Subject=$approved
        ? '[DEV QA] Actualització de la verificació de matrícula'
        : '[DEV QA] Revisió de la tarifa de matrícula';
    $message=$approved
        ? 'La revisió de la sol·licitud de descompte s ha resolt. Accedeix al teu portal per consultar la matrícula. Aquest avís no confirma cap pagament.'
        : 'La revisió de la sol·licitud de descompte s ha resolt. Accedeix al teu portal per consultar i acceptar, si escau, una oferta de matrícula actualitzada. No s ha efectuat cap pagament.';
    $mailer->isHTML(true);
    $mailer->Body='<p><strong>DEV / simulació UC116</strong></p><p>'
        .htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</p>';
    $mailer->AltBody="DEV / simulació UC116\n".$message;
    // Claim once: SENDING/unknown SMTP is NEVER retried automatically.
    $delivery=new NotificationOutboxDeliveryService(new UuidGenerator());
    $claim=$delivery->claim($sif,$uuid,'SMTP');
    if(($claim['should_send']??false)!==true){
        echo json_encode(['ok'=>true,'status'=>$claim['status']??'UNKNOWN',
            'reason'=>$claim['reason']??'NOT_SENDABLE'],JSON_THROW_ON_ERROR),PHP_EOL;
        exit(0);
    }
    try {
        $fresh=$source->load($sif,$web,$uuid);
        if($fresh['decision']!==$original['decision']
            ||$fresh['notice']['PAYLOAD_JSON']!==$original['notice']['PAYLOAD_JSON']
            ||$fresh['notice']['RECIPIENT_HASH']!==$original['notice']['RECIPIENT_HASH']){
            throw new RuntimeException('UC116_NOTICE_CHANGED_AFTER_CLAIM');
        }
    } catch(Throwable $error) {
        $delivery->complete($sif,$uuid,(string)$claim['uuid_delivery_attempt'],
            false,null,'PRE_SEND_SOURCE_CONFLICT');
        echo '{"ok":false,"status":"FAILED","reason":"PRE_SEND_CONFLICT"}',PHP_EOL;
        exit(2);
    }
    try {$accepted=$mailer->send();}
    catch(Throwable $error){
        // SMTP may have accepted the mail; the row stays SENDING for manual reconciliation.
        echo '{"ok":false,"status":"SENDING","reason":"AMBIGUOUS_SMTP"}',PHP_EOL;
        exit(2);
    }
    if($accepted!==true){
        $delivery->complete($sif,$uuid,(string)$claim['uuid_delivery_attempt'],
            false,null,'SMTP_SEND_FAILED');
        echo '{"ok":false,"status":"FAILED"}',PHP_EOL;
        exit(1);
    }
    $reference=trim((string)$mailer->getLastMessageID());
    $complete=$delivery->complete($sif,$uuid,(string)$claim['uuid_delivery_attempt'],
        true,$reference!==''?$reference:null);
    // SENT means delivered to TEST INBOX, not to the real student.
    echo json_encode(['ok'=>true,'status'=>$complete['status'],
        'recipient_class'=>'QA_ONLY'],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $error){
    echo '{"ok":false,"status":"ERROR","error_code":"UC116_NOTIFY_NOT_READY"}',PHP_EOL;
    exit(2);
}