<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require dirname(__DIR__,2).'/intranet/app/IntranetGiftCardAccess.php';

use Prisma\Sif\Service\GiftCardRecoveryService as Recovery;
use Prisma\Sif\Exception\SifException;

function checkRecovery(bool $value,string $label): void {
    if(!$value) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejectsRecovery(callable $fn,string $label):void{
    $rejected=false;
    try{$fn();}catch(SifException $e){$rejected=true;}
    checkRecovery($rejected,$label);
}
$env=['SIF_ENV'=>'development','SIF_GIFT_CARD_RECOVERY_ENABLED'=>'1','SIF_GIFT_CARD_READ_ROLES'=>'10','SIF_GIFT_CARD_RESEND_ROLES'=>'20'];
$old=[];
foreach($env as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
try{
    $actor=['source_channel'=>'INTERNAL_API','request_id'=>'12345678-1234-4234-8234-123456789abc','actor_id'=>'qa-operator','roles'=>['10','INTRANET_GIFT_CARD_READ_GRANTED']];
    checkRecovery(Recovery::inspectDocument(fn()=>null)==='NOT_AVAILABLE','missing document is unavailable');
    checkRecovery(Recovery::inspectDocument(fn()=>['bytes'=>'private'])==='AVAILABLE','verified document available without returning its bytes');
    checkRecovery(Recovery::inspectDocument(fn()=>false)==='REVIEW_REQUIRED','unexpected result requires review');
    checkRecovery(Recovery::inspectDocument(static function(){throw new RuntimeException('private path or identity');})==='REVIEW_REQUIRED','verification error is sanitized');
    checkRecovery(Recovery::authorize($actor,'inspect')==='10','explicit read authorized');
    checkRecovery(Recovery::authorize($actor,'download')==='10','explicit download authorized');
    rejectsRecovery(fn()=>Recovery::authorize($actor,'resend'),'read not resend');
    $bad=$actor;$bad['roles']=['10'];
    rejectsRecovery(fn()=>Recovery::authorize($bad,'download'),'missing signed route assertion blocked');
    $bad['roles']=['WEB','INTRANET_GIFT_CARD_READ_GRANTED'];
    rejectsRecovery(fn()=>Recovery::authorize($bad,'download'),'technical WEB role blocked');
    $writer=$actor;$writer['roles']=['20','INTRANET_GIFT_CARD_RESEND_GRANTED'];
    checkRecovery(Recovery::authorize($writer,'resend')==='20','explicit resend role authorized');
    putenv('SIF_GIFT_CARD_RESEND_ROLES=');
    rejectsRecovery(fn()=>Recovery::authorize($writer,'resend'),'empty grant list blocked');
    putenv('SIF_GIFT_CARD_RECOVERY_ENABLED=0');
    rejectsRecovery(fn()=>Recovery::authorize($actor,'download'),'disabled blocks');
    putenv('SIF_GIFT_CARD_RECOVERY_ENABLED=1');
    putenv('SIF_ENV=production');
    rejectsRecovery(fn()=>Recovery::authorize($actor,'download'),'PROD blocked');
    checkRecovery(IntranetGiftCardAccess::canAccess(['10'],'10','20',false),'VIEW allows consultation');
    checkRecovery(!IntranetGiftCardAccess::canAccess(['10'],'10','20',true),'VIEW not EDIT');
    checkRecovery(!IntranetGiftCardAccess::canAccess(['20'],'10','20',true),'EDIT not VIEW');
    checkRecovery(IntranetGiftCardAccess::canAccess(['10','20'],'10','20',true),'VIEW and EDIT required');
    checkRecovery(!IntranetGiftCardAccess::canAccess(['10'],'','10',false),'missing ACL denied');
}finally{foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
