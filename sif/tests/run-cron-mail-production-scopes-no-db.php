<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\TransitionalCronEnvironment as Policy;
use Prisma\Sif\Service\RedsysDeniedPaymentNoticePolicy as Denied;

function verify(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
}
$scopes=['MANUAL'=>'MANUAL_MAIL','RECEIPT'=>'PACK_GROUP_MAIL','LEGACY_COURSE'=>'LEGACY_COURSE_MAIL',
    'DENIED'=>'DENIED_MAIL','DISCOUNT'=>'DISCOUNT_MAIL','USOC'=>'USOC_MAIL','NOVICE'=>'NOVICE_MAIL'];
putenv('SIF_ENV=production');
putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture.invalid;dbname=gestio');
foreach (['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'] as $flag) putenv($flag.'=0');
foreach (['SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED'] as $flag) putenv($flag.'=1');
foreach ($scopes as $scope=>$prefix) {
    putenv('SIF_CRON_'.$prefix.'_PROD_ENABLED=0');
    putenv('SIF_CRON_'.$prefix.'_PROD_LEGACY_DRAIN_CONFIRMED=0');
}
foreach ($scopes as $scope=>$prefix) {
    $enable='SIF_CRON_'.$prefix.'_PROD_ENABLED';
    $drain='SIF_CRON_'.$prefix.'_PROD_LEGACY_DRAIN_CONFIRMED';
    verify(!Policy::productionMailReady($scope),'Default OFF '.$scope);
    putenv($enable.'=1');
    verify(!Policy::productionMailReady($scope),'Drain required '.$scope);
    putenv($drain.'=1');
    verify(Policy::productionMailReady($scope),'Own gates '.$scope);
    foreach ($scopes as $other=>$ignored) if ($other!==$scope) verify(!Policy::productionMailReady($other),'Other lane stays OFF');
    putenv('SIF_FISCAL_QR_ENABLED=1');
    verify(!Policy::productionMailReady($scope),'QR mode blocked');
    putenv('SIF_FISCAL_QR_ENABLED=0');
    putenv('SIF_AEAT_ENABLED=1');
    verify(!Policy::productionMailReady($scope),'AEAT mode blocked');
    putenv('SIF_AEAT_ENABLED=0');
    putenv($enable.'=0');
    putenv($drain.'=0');
}
foreach (['SIF_GIFT_DENIED_NOTICE_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED',
    'SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED','SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED'] as $flag) putenv($flag.'=0');
putenv('SIF_CRON_DENIED_MAIL_PROD_ENABLED=1');
putenv('SIF_CRON_DENIED_MAIL_PROD_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED=0');
verify(Denied::types()===['CURS','PACK','GRUP'] && Denied::types(true)===[] && Denied::codes(true)===[], 'Commercial inspect only');
putenv('SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED=1');
verify(Denied::types(false,true)===['CURS','PACK','GRUP'] && !Denied::giftSmtpAllowed(), 'Commercial cannot open REGAL');
foreach (['SIF_GIFT_DENIED_NOTICE_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED',
    'SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED','SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED'] as $flag) putenv($flag.'=1');
putenv('SIF_CRON_DENIED_MAIL_PROD_ENABLED=0');
verify(Denied::codes(true)===Denied::codesFor('REGAL'), 'REGAL remains separate');
verify(Policy::expectedSchema('sif')==='factures' && Policy::expectedSchema('web')==='gestio','Production identity');
putenv('SIF_ENV=preproduction');
verify(Policy::expectedSchema('sif')==='sif_pre' && Policy::expectedSchema('web')==='web_pre','PRE identity');
putenv('SIF_CRON_MANUAL_MAIL_PRE_ENABLED=0');
verify(!Policy::mailReady('MANUAL'),'PRE manual default OFF');
putenv('SIF_CRON_MANUAL_MAIL_PRE_ENABLED=1');
verify(Policy::mailReady('MANUAL'),'PRE manual explicit opt-in');
echo "CRON_MAIL_PRODUCTION_SCOPES_OK\n";
