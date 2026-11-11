<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\DiscountEvidenceNoticeDeliverySource;
use Prisma\Sif\Service\DiscountEvidenceNoticeContent;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile;
use Prisma\Sif\Service\CourseLegacyNoticePolicy;

// Never perform SMTP unless --send, explicit DEV flag and QA target.
$send=in_array('--send',$argv,true);
if(count($argv)>2||isset($argv[1])&&!in_array($argv[1],['--send','--dry-run'],true)){
    fwrite(STDERR,"Usage: php process-discount-evidence-notices.php [--dry-run|--send]\n");exit(64);
}
try{
    // Cron inherits no web environment: load the private runtime before gates.
    $config=require dirname(__DIR__).'/config/sif.php';
    if(getenv('SIF_ENV')!=='development'||($send && getenv('SIF_UC116_SMTP_DEV_ENABLED')!=='1')){
        throw new RuntimeException('UC116 SMTP remains disabled.');
    }
    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
    if((string)$sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
        ||(string)$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'){
        throw new RuntimeException('UC116 notification schemas are not DEV.');
    }
    $stmt=$sif->query("SELECT UUID_NOTIFICATION FROM notification_outbox WHERE STATUS='PENDING' "
        ."AND TEMPLATE_CODE IN ('UC116_REVIEW_COMPLETED_ALUMNE','COURSE_PRICE_UPDATED_ALUMNE') "
        .'AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT<=CURRENT_TIMESTAMP(6)) '
        .'ORDER BY CREATED_AT,ID LIMIT 1');
    $uuid=$stmt->fetchColumn();
    if(!is_string($uuid)||$uuid===''){echo '{"ok":true,"status":"IDLE"}',PHP_EOL;exit(0);}
    $source=new DiscountEvidenceNoticeDeliverySource();
    $verified=$source->load($sif,$web,$uuid);
    if(!$send){echo '{"ok":true,"status":"READY","send":false,"sensitive_document_included":false}',PHP_EOL;exit(0);}
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if(getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'
        ||!filter_var($qa,FILTER_VALIDATE_EMAIL)||strpbrk($qa,"\r\n")!==false
        ||!CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            getenv('WEB_DEV_SMTP_MODE'),getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),$qa)){
        throw new RuntimeException('UC116 QA SMTP address is required.');
    }
    $smtp=(new DiscountSecretaryLegacySmtpProfile())->resolve($web,'development');
    $smtp['env']='development';$smtp['dev_test_recipient']=$qa;
    $transport=new NotificationPhpMailerTransport($smtp);
    $message=DiscountEvidenceNoticeContent::build($verified['email'],$verified['review_result']??null);
    $delivery=new NotificationOutboxDeliveryService(new UuidGenerator());
    $claim=$delivery->claim($sif,$uuid,'SMTP');
    if(($claim['should_send']??false)!==true){
        echo json_encode(['ok'=>true,'status'=>$claim['status']??'REVIEW_REQUIRED'],JSON_THROW_ON_ERROR),PHP_EOL;exit(0);
    }
    try{
        $fresh=$source->load($sif,$web,$uuid);
        if($fresh['plan']!==$verified['plan']||$fresh['email']!==$verified['email']
            ||($fresh['review_result']??null)!==($verified['review_result']??null)){
            throw new RuntimeException('UC116 notification source changed.');
        }
    }catch(Throwable){
        $delivery->complete($sif,$uuid,(string)$claim['uuid_delivery_attempt'],false,null,'PRE_SEND_CONFLICT');
        echo '{"ok":false,"status":"FAILED","reason":"PRE_SEND_CONFLICT"}',PHP_EOL;exit(2);
    }
    $messageKey=($verified['notification']['TEMPLATE_CODE']==='COURSE_PRICE_UPDATED_ALUMNE'?'UC020B|PRICE|ID:':'UC116|REVIEW|ID:').$uuid;
    try{$messageId=$transport->send($message,$messageKey);}
    catch(Throwable){
        // The SMTP service may have accepted this message. Leave SENDING:
        // do not issue a second attempt until reconciled by a human.
        echo '{"ok":false,"status":"SENDING","reason":"AMBIGUOUS_SMTP"}',PHP_EOL;exit(2);
    }
    $done=$delivery->complete($sif,$uuid,(string)$claim['uuid_delivery_attempt'],true,$messageId);
    echo json_encode(['ok'=>true,'status'=>$done['status']],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable){
    fwrite(STDERR,"UC116 notice delivery configuration or dependencies unavailable.\n");exit(2);
}
