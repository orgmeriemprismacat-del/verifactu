<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\GiftFiscalDeliveryPolicy as Policy;
use Prisma\Sif\Service\GiftFiscalDeliveryPlanner as Planner;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker as Worker;
use Prisma\Sif\Service\NotificationPhpMailerTransport as Transport;

$vars=['SIF_ENV'=>'production',Policy::POLICY_ENV=>Planner::POLICY,Policy::PRODUCTION_ENV=>'1',
    'SIF_POSTPAYMENT_GIFT_SMTP_ENABLED'=>'1','SIF_REDSYS_GIFT_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_NOTIFICATION_SMTP_ENABLED'=>'1',
    'SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'1','SIF_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.test'];
$old=[];$count=0;
$check=static function(bool $ok,string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$count;echo 'PASS: '.$label.PHP_EOL;
};
foreach ($vars as $k=>$v) $old[$k]=getenv($k);
try {
    // FTP deployments use an explicit manifest, not recursive discovery.
    $root=dirname(__DIR__);
    $inventory=json_decode(file_get_contents($root.'/config/pay-domain-deployment.json'),true,512,JSON_THROW_ON_ERROR);
    foreach (['FiscalInvoiceDeliveryFence','GiftFiscalDeliveryEvidence','GiftFiscalDeliveryPlanner',
        'GiftFiscalDeliveryPolicy','GiftFiscalDeliveryProducer','GiftFiscalDeliveryReceipt',
        'GiftFiscalDeliverySweep','GiftFiscalInvoiceMailComposer'] as $class) {
        $path='src/Service/'.$class.'.php';
        $check(is_file($root.'/'.$path) && count(array_keys($inventory['sifFiles'],$path,true))===1,
            'PAY deployment contains '.$class.' exactly once');
    }
    foreach (['environments/development.runtime-secrets.example.ini',
        'environments/preproduction.runtime-secrets.example.ini',
        'environments/production.runtime-secrets.example.ini',
        'environments/test.runtime-secrets.example.ini',
        'pay-domain.runtime-secrets.example.ini',
        'pay-domain.development.runtime-secrets.example.ini'] as $template) {
        $ini=file_get_contents($root.'/config/'.$template);
        $check(is_string($ini) && preg_match_all('/^SIF_GIFT_FISCAL_DELIVERY_POLICY=""$/m',$ini)===1
            && preg_match_all('/^SIF_GIFT_FISCAL_DELIVERY_ALLOW_PRODUCTION="0"$/m',$ini)===1,
            'fiscal disabled in '.$template);
    }
    foreach ($vars as $k=>$v) putenv($k.'='.$v);
    $check(Policy::flagsReady(),'PROD explicit fiscal flags');
    $check(Worker::giftSmtpReady() && Policy::enabled(),'combined #2148/#2061 enables PROD with all explicit gates');
    $check(!array_intersect(Worker::GIFT_FISCAL_CODES, Worker::GIFT_RECEIPT_CODES)
        && !array_intersect(Worker::GIFT_FISCAL_CODES, Worker::PAYMENT_RECEIPT_CODES),
        'fiscal has independent worker scope');
    $message=['to'=>'fiscal@example.test','attachments'=>[['name'=>'factura.pdf','bytes'=>'synthetic']],
        'archive_payment_copy'=>false];
    Transport::assertGiftFiscalDestination($message,'UC017|FISCAL|'.str_repeat('a',64),
        'fiscal@example.test','production','production');
    $check(true,'authorized PROD fiscal envelope');
    foreach (['buyer@example.test','resguard.gestio@formacio.prisma.cat'] as $wrong) {
        $blocked=false;
        try { Transport::assertGiftFiscalDestination($message,'UC017|FISCAL|'.str_repeat('a',64),
            $wrong,'production','production'); }
        catch (RuntimeException) { $blocked=true; }
        $check($blocked,'PROD cannot substitute fiscal recipient');
    }
    foreach ($vars as $k=>$v) {
        if (in_array($k,['SIF_ENV','SIF_DEV_SMTP_TEST_RECIPIENT'],true)) continue;
        foreach (['','0','true','unexpected'] as $bad) {
            putenv($k.'='.$bad);
            $check(!Policy::flagsReady() && !Policy::enabled(),'fail closed '.$k.'='.$bad);
        }
        putenv($k.'='.$v);
    }
    putenv(Policy::PRODUCTION_ENV.'=0');
    $check(Worker::giftSmtpReady() && !Policy::enabled(),'commercial PROD remains independent of fiscal opt-in');
    $blocked=false;
    try { Transport::assertGiftFiscalDestination($message,'UC017|FISCAL|'.str_repeat('a',64),
        'fiscal@example.test','production','production'); }
    catch (RuntimeException) { $blocked=true; }
    $check($blocked,'transport cannot bypass fiscal production switch');
    putenv('SIF_ENV=preproduction');
    $check(Policy::flagsReady(),'PRE does not require PROD-specific opt-in');
    putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
    $check(!Policy::flagsReady(),'PRE still requires UC058 real recipient authorization');
    putenv('SIF_ENV=development');
    $check(Policy::flagsReady(),'DEV QA can run without production opt-in');
    putenv('SIF_DEV_SMTP_TEST_RECIPIENT=resguard.gestio@formacio.prisma.cat');
    $check(!Policy::flagsReady(),'DEV cannot deliver fiscal PDF to internal archive');
    putenv('SIF_DEV_SMTP_TEST_RECIPIENT=invalid');
    $check(!Policy::flagsReady(),'DEV invalid QA denied');
    putenv('SIF_ENV=test');
    $check(!Policy::flagsReady(),'TEST never sends');
    putenv('SIF_ENV=local');
    $check(!Policy::flagsReady(),'unknown environment denied');
} finally {
    foreach ($old as $k=>$v) putenv($v===false?$k:$k.'='.$v);
}
echo $count.' checks passed'.PHP_EOL;
