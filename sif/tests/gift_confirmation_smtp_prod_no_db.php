<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\PrivatePaymentNotificationWorker as Worker;
use Prisma\Sif\Service\GiftPaymentResguard as Resguard;
use Prisma\Sif\Service\CourseLegacyNoticePolicy as Course;

function expect(bool $condition,string $message):void {
    if (!$condition) throw new RuntimeException($message);
}
$flags=['SIF_POSTPAYMENT_GIFT_SMTP_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED',
    'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_SMTP_ENABLED',
    'SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_GIFT_WEB_CARD_ENABLED','SIF_GIFT_WEB_CARD_HTTPS_ENABLED'];
$restore=[];
foreach(array_merge($flags,['SIF_ENV','SIF_GIFT_CARD_RECOVERY_ENABLED','SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED']) as $key){
    $restore[$key]=getenv($key);
}
try {
    putenv('SIF_ENV=production');
    foreach($flags as $flag)putenv($flag.'=0');
    expect(!Worker::giftSmtpReady()&&!Resguard::smtpAllowed(),'PROD default off');
    foreach($flags as $flag)putenv($flag.'=1');
    expect(Worker::giftSmtpReady()&&Resguard::smtpAllowed(),'PROD enabled only by coordinated flags');
    foreach($flags as $flag){
        putenv($flag.'=0');
        expect(!Worker::giftSmtpReady()&&!Resguard::smtpAllowed(),'Missing flag must block '.$flag);
        putenv($flag.'=1');
    }
    expect(!Course::smtpRecipientPolicyReady(),'No CURS/PACK/GRUP recipient gate expansion');
    $reflection=new ReflectionClass(Worker::class);
    $generic=$reflection->newInstanceWithoutConstructor();
    $gift=$reflection->newInstanceWithoutConstructor();
    $scope=$reflection->getProperty('giftReceiptScope');
    $scope->setValue($gift,true);
    $ready=$reflection->getMethod('giftScopeReady');
    expect(!$ready->invoke($generic)&&$ready->invoke($gift),'Dedicated PROD scope only');
    putenv('SIF_GIFT_CARD_RECOVERY_ENABLED=1');
    expect(!$reflection->getMethod('giftResendReady')->invoke(null),'PROD recovery remains deferred');
    putenv('SIF_ENV=test');
    expect(!Worker::giftSmtpReady()&&!Resguard::smtpAllowed(),'TEST never sends');
    putenv('SIF_ENV=preproduction');
    putenv('SIF_GIFT_WEB_CARD_HTTPS_ENABLED=0');
    expect(Worker::giftSmtpReady(),'PRE preserves existing gate');
    putenv('SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED=0');
    expect(!Resguard::smtpAllowed(),'PRE archive remains opt-in');
    putenv('SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED=1');
    expect(Resguard::smtpAllowed(),'PRE archive authorized');
    putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
    expect(!Worker::giftSmtpReady(),'PRE recipient authorization required');
    echo "REGAL PROD SMTP flag/scope checks PASS\n";
} finally {
    foreach($restore as $key=>$value){
        if($value===false)putenv($key);else putenv($key.'='.$value);
    }
}
