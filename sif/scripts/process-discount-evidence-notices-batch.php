<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\DiscountEvidenceNoticeDeliverySource;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile;
use Prisma\Sif\Service\CourseLegacyNoticePolicy;

// Never perform SMTP unless --send, explicit DEV flag and QA target.
$send=in_array('--send',$argv,true);
if(count($argv)>2||isset($argv[1])&&!in_array($argv[1],['--send','--dry-run'],true)){
    fwrite(STDERR,"Usage: php process-discount-evidence-notices.php [--dry-run|--send]\n");exit(64);
}
// Fixed stage codes only; never persist exception messages, SQL or recipient data.
$stage='CONFIGURATION';
try{
    // Cron inherits no web environment: load the private runtime before gates.
    $config=require dirname(__DIR__).'/config/sif.php';
    $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env=$policy::environment($config);
    if($env==='production' ? !$policy::productionMailReady('DISCOUNT',$send) : ($send && getenv('SIF_UC116_SMTP_DEV_ENABLED')!=='1')){
        throw new RuntimeException('UC116 SMTP remains disabled.');
    }
    if($env==='production') $policy::assertTransitional($config);
    $stage='DATABASE_CONNECT';
    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeCronWebReader($config);
    $stage='DATABASE_SCOPE';
    if((string)$sif->query('SELECT DATABASE()')->fetchColumn()!==$policy::expectedSchema('sif')
        ||(string)$web->query('SELECT DATABASE()')->fetchColumn()!==$policy::expectedSchema('web')){
        throw new RuntimeException('UC116 notification schemas are not DEV.');
    }
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    $smtp=null;$source=null;$factory=null;$delivery=null;
    $configure=static function()use($send,$qa,$web,$policy,&$smtp,&$source,&$factory,&$delivery,&$stage):void{
      if($smtp!==null)return;
      if($send&&(getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'
        ||!$policy::mailReady('DISCOUNT')||(getenv('SIF_ENV') === 'development' && strpbrk($qa,"\r\n")!==false)
        ||(getenv('SIF_ENV') === 'development' && !CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            getenv('WEB_DEV_SMTP_MODE'),getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),$qa)))){
        throw new RuntimeException('UC116 QA SMTP address is required.');
    }
      $stage='SMTP_PROFILE';
      $smtp=(new DiscountSecretaryLegacySmtpProfile())->resolve($web,(string)getenv('SIF_ENV'),'DISCOUNT');
      $smtp['env']=(string)getenv('SIF_ENV');$smtp['dev_test_recipient']=$qa;
      $delivery=new NotificationOutboxDeliveryService(new UuidGenerator());
      $source=new DiscountEvidenceNoticeDeliverySource();
      $factory=new \Prisma\Sif\Service\DiscountEvidenceNoticeMessageFactory();
    };
    $quarantine=$send?static function(string $bad)use(&$delivery,$configure,$sif):void{
        $configure();
        $held=$delivery->claim($sif,$bad,'SMTP');
        if(($held['should_send']??false)===true)$delivery->complete($sif,$bad,(string)$held['uuid_delivery_attempt'],false,null,'SOURCE_REVIEW_REQUIRED');
    }:null;
    // One cron invocation drains up to 20 independent committed notices.
    // Keep each canonical claim/ACK transaction; never replay SENDING or SENT.
    $batchStarted=microtime(true);
    $batchLimit=$send?20:1;
    $batchSelected=0;$batchSent=0;$batchBlocked=0;$batchStatus='IDLE';
    for($batchIndex=0;$batchIndex<$batchLimit
        && ($batchIndex===0 || microtime(true)-$batchStarted<45.0);++$batchIndex){
    $stage='OUTBOX_SELECTION';
    $selected=(new \Prisma\Sif\Service\DiscountEvidenceNoticeQueue())->nextReady($sif,
        static function(string $candidate)use(&$source,&$factory,$sif,$web,&$smtp,$configure,&$stage):array{
            $configure();
            $stage='SOURCE_VERIFICATION';
            $sourceData=$source->load($sif,$web,$candidate);
            $stage='MESSAGE_RENDER';
            return ['source'=>$sourceData,'built'=>$factory->build(
                $sif,$web,$sourceData,$smtp,
                static function(string $substage)use(&$stage):void{$stage=$substage;}
            )];
        },$quarantine);
    $batchBlocked+=(int)($selected['blocked']??0);
    if($selected['status']!=='READY'){
        $batchStatus=(string)$selected['status'];
        break;
    }
    ++$batchSelected;
    $uuid=$selected['uuid'];$verified=$selected['verified']['source'];$built=$selected['verified']['built'];
    if(!$send){echo '{"ok":true,"status":"READY","send":false,"sensitive_document_included":false}',PHP_EOL;exit(0);}
    $message=$built['message'];
    $stage='DELIVERY_CLAIM';
    $claim=$delivery->claim($sif,$uuid,'SMTP');
    if(($claim['should_send']??false)!==true){
        // Another cron may have claimed it; do not spin over the same PENDING row.
        $batchStatus=(string)($claim['status']??'REVIEW_REQUIRED');
        break;
    }
    $stage='POSTCLAIM_RECHECK';
    try{
        $fresh=$source->load($sif,$web,$uuid);
        $freshBuilt=$factory->build($sif,$web,$fresh,$smtp);
        if(!hash_equals($built['fingerprint'],$freshBuilt['fingerprint'])||$fresh['plan']!==$verified['plan']||$fresh['email']!==$verified['email']
            ||($fresh['review_result']??null)!==($verified['review_result']??null)){
            throw new RuntimeException('UC116 notification source changed.');
        }
    }catch(Throwable){
        $delivery->complete($sif,$uuid,(string)$claim['uuid_delivery_attempt'],false,null,'PRE_SEND_CONFLICT');
        echo json_encode(['ok'=>false,'status'=>'FAILED','stage'=>'POSTCLAIM_RECHECK',
            'reason'=>'PRE_SEND_CONFLICT','selected'=>$batchSelected,
            'processed'=>$batchSent,'not_sent'=>$batchSelected-$batchSent],JSON_THROW_ON_ERROR),PHP_EOL;exit(2);
    }
    $message=$freshBuilt['message'];
    $messageKey=(in_array($verified['notification']['TEMPLATE_CODE'],['COURSE_PRICE_UPDATED_ALUMNE','COURSE_PRICE_UPDATED_SECRETARIA'],true)?'UC020B|PRICE|ID:':'UC116|REVIEW|ID:').$uuid;
    $stage='SMTP_SEND';
    $transport=new NotificationPhpMailerTransport($smtp);
    try{$messageId=$transport->send($message,$messageKey);}
    catch(Throwable){
        // The SMTP service may have accepted this message. Leave SENDING:
        // do not issue a second attempt until reconciled by a human.
        echo json_encode(['ok'=>false,'status'=>'SENDING','stage'=>'SMTP_SEND',
            'reason'=>'AMBIGUOUS_SMTP','selected'=>$batchSelected,
            'processed'=>$batchSent,'not_sent'=>$batchSelected-$batchSent],JSON_THROW_ON_ERROR),PHP_EOL;exit(2);
    }
    $stage='PERSIST_DELIVERY_ACK';
    $done=$delivery->complete($sif,$uuid,(string)$claim['uuid_delivery_attempt'],true,$messageId);
    if(($done['status']??null)!=='SENT'){
        throw new RuntimeException('Delivery ACK is not confirmed SENT.');
    }
    ++$batchSent;
    $batchStatus='SENT';
    }
    // An existing SENDING/FAILED/REVIEW state must never be reported as a
    // successful cron run merely because we intentionally refused to resend.
    $batchOk=in_array($batchStatus,['IDLE','SENT','PENDING'],true);
    echo json_encode([
        'ok'=>$batchOk,
        'status'=>$batchStatus==='IDLE' && $batchSent>0?'SENT':$batchStatus,
        'batch_limit'=>$batchLimit,'selected'=>$batchSelected,
        'processed'=>$batchSent,'blocked'=>$batchBlocked,
        'not_sent'=>$batchSelected-$batchSent,
    ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    exit($batchOk?0:2);
}catch(Throwable $failure){
    // Fail closed. Before the claim, all errors leave PENDING untouched except
    // any explicitly quarantined older notice. After claim/SMTP, always review
    // the existing attempt before deciding whether to retry.
    $requiresReview=in_array($stage,[
        'DELIVERY_CLAIM','POSTCLAIM_RECHECK','SMTP_SEND','PERSIST_DELIVERY_ACK'
    ],true);
    $reason=$failure instanceof \Prisma\Sif\Exception\SifException
        ? match($failure->getCode()){
            409=>'SOURCE_CONFLICT',422=>'SOURCE_VALIDATION_FAILED',
            503=>'DEPENDENCY_UNAVAILABLE',default=>'SOURCE_REJECTED'
          }
        : ($failure instanceof \PDOException?'DATABASE_ERROR':'UNEXPECTED_FAILURE');
    // Known, code-owned dependency errors only. Do not output exception text.
    if($failure instanceof \Prisma\Sif\Exception\SifException
        && $failure->getCode()===503){
        $reason=match($failure->getMessage()){
            'Discount payment handoff requires the canonical SIF course checkout.'
                =>'COURSE_CHECKOUT_CUTOVER_DISABLED',
            'Private CURS payment handoff runtime unavailable.'
                =>'PRIVATE_SHORT_TOKEN_ROOT_UNAVAILABLE',
            'CURS payment handoff helper unavailable.'
                =>'PRIVATE_SHORT_TOKEN_HELPER_UNAVAILABLE',
            'Bookmarkable documentary payment invitation unavailable.'
                =>'BOOKMARKABLE_KEY_UNAVAILABLE',
            'Discount payment source unavailable.'
                =>'ENROLLMENT_READ_UNAVAILABLE',
            'Novice payment readiness unavailable.',
            'Novice payment readiness result incomplete.'
                =>'NOVICE_READ_UNAVAILABLE',
            'UC020b payment fence lookup unavailable.'
                =>'UC020B_FENCE_READ_UNAVAILABLE',
            'UC020b checkout source lookup unavailable.'
                =>'UC020B_PROVENANCE_READ_UNAVAILABLE',
            'Enrollment mail read cannot start',
            'Enrollment mail read cannot finish',
            'Enrollment mail context cannot be read',
            'Enrollment mail context query failed',
            'Enrollment mail context result incomplete'
                =>'MAIL_CONTEXT_READ_UNAVAILABLE',
            default=>$reason
        };
    }
    echo json_encode([
        'ok'=>false,
        'status'=>$requiresReview?'REVIEW_REQUIRED':'ERROR',
        'stage'=>$stage,
        'reason'=>$reason,
        'batch_limit'=>$batchLimit??1,
        'selected'=>$batchSelected??0,
        'processed'=>$batchSent??0,
        'blocked'=>$batchBlocked??0,
        'not_sent'=>($batchSelected??0)-($batchSent??0),
    ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
    exit(2);
}
