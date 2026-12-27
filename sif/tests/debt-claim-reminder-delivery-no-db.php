<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/src/Service/DebtClaimReminderDeliveryWorker.php';
require_once dirname(__DIR__).'/src/Service/DebtClaimReminderSource.php';

use Prisma\Sif\Service\DebtClaimReminderDeliveryWorker as Worker;
use Prisma\Sif\Service\DebtClaimReminderSource as Source;

function checkReminder(bool $condition): void {
    if (!$condition) throw new RuntimeException('Unexpected UC012 delivery outcome');
}

// Dispatch is private and is invoked in production only after the canonical
// lifecycle returns should_send=true. These fakes never invoke real SMTP.
$dispatch=new ReflectionMethod(Worker::class,'dispatch');
$dispatch->setAccessible(true);
$scenarios=[
    'ok'=>['SENT',['prepare','send','complete:accepted','notice']],
    'pre_send'=>['FAILED_PRE_SEND',['prepare','complete:failed']],
    'pre_send_persist'=>['REVIEW_REQUIRED',['prepare','complete:failed']],
    'smtp_timeout'=>['AMBIGUOUS_REVIEW',['prepare','send']],
    'empty_acceptance'=>['AMBIGUOUS_REVIEW',['prepare','send']],
    'accepted_persist'=>['ACCEPTED_UNRECORDED_REVIEW',['prepare','send','complete:accepted']],
    'unexpected_ledger'=>['REVIEW_REQUIRED',['prepare','send','complete:accepted']],
    'notice_persist'=>['ACCEPTED_UNRECORDED_REVIEW',['prepare','send','complete:accepted','notice']],
];
foreach ($scenarios as $scenario=>[$status,$expected]) {
    $calls=[];
    $prepare=static function()use(&$calls,$scenario):array{
        $calls[]='prepare';
        if (str_starts_with($scenario,'pre_send')) throw new DomainException('Changed payer');
        return ['to'=>'payer@example.invalid'];
    };
    $send=static function(array $message)use(&$calls,$scenario):string{
        $calls[]='send';
        checkReminder($message['to']==='payer@example.invalid');
        if ($scenario==='smtp_timeout') throw new RuntimeException('Unknown provider outcome');
        return $scenario==='empty_acceptance'?'':'message-id';
    };
    $complete=static function(bool $accepted,?string $ref,?string $error)use(&$calls,$scenario):array{
        $calls[]=$accepted?'complete:accepted':'complete:failed';
        checkReminder($accepted?($ref==='QA:message-id'&&$error===null):($ref===null&&$error==='PRE_SEND_CONFLICT'));
        if (in_array($scenario,['accepted_persist','pre_send_persist'],true)) throw new RuntimeException('Commit uncertain');
        return ['status'=>$scenario==='unexpected_ledger'?'SENDING':($accepted?'SENT':'FAILED')];
    };
    $notice=static function()use(&$calls,$scenario):array{
        $calls[]='notice';
        if ($scenario==='notice_persist') throw new RuntimeException('Event commit uncertain');
        return ['event'=>['result'=>'APPLIED']];
    };
    checkReminder($dispatch->invoke(null,$prepare,$send,$complete,$notice)===$status && $calls===$expected);
}
checkReminder(Source::payerIdentity(42,'')===['INDIVIDUAL',hash('sha256','INSC|42')]);
checkReminder(Source::payerIdentity(42,' school ')===['ENTITY',hash('sha256','ENTITY|SCHOOL')]);
checkReminder(Worker::CODES===['UC012_DEBT_CLAIM_FIRST','UC012_DEBT_CLAIM_COURSE_END','UC012_DEBT_CLAIM_DEFAULTER']);

echo "PASS UC012 delivery sequencing and historical identity\n";
