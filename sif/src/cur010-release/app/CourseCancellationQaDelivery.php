<?php
declare(strict_types=1);
require_once __DIR__.'/MailSMTPComvive.php';

use Prisma\Sif\Service\CourseCancellationNoticeOutbox;

/** Private DEV-only transport for an already re-resolved sealed envelope.
 * Never writes a natural SMTP ACK. No flag is enabled by this composition. */
final class CourseCancellationQaDelivery
{
    public function __construct(private object $intranet,private ?Closure $remoteTransport=null,private ?Closure $remoteQaConfig=null) {}
    public function deliver(PDO $sif,PDO $web,array $m,array $pending,Closure $guard):void
    {
        if (getenv('SIF_ENV')!=='development') return;
        $cfg=$this->remoteQaConfig===null?['qa'=>getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1',
            'qa_recipient'=>trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'))]:($this->remoteQaConfig)();
        if (($cfg['qa']??null)!==true || !filter_var($cfg['qa_recipient']??null,FILTER_VALIDATE_EMAIL)) return;
        $i=$pending['intent'];$e=$pending['envelope'];
        MailSMTPComvive::qaEnvelope($e,$cfg['qa_recipient']);
        $outbox=new CourseCancellationNoticeOutbox();
        $claim=$outbox->claimQa($sif,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$guard);
        if (($claim['should_send']??null)!==true) return;
        if ($guard()!==true) throw new DomainException('CUR010 QA lease lost');
        if (($this->remoteTransport===null?MailSMTPComvive::sendQaEnvelope($e,$this->intranet):($this->remoteTransport)($e))!=='qa')
            throw new RuntimeException('CUR010 QA delivery not acknowledged; inspect original attempt');
        $outbox->completeQa($sif,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$claim['uuid_delivery_attempt'],$guard);
    }
}
