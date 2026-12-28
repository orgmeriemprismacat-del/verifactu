<?php
declare(strict_types=1);
require __DIR__.'/../app/MailConfig.php';
require dirname(__DIR__,2).'/sif/src/autoload.php';
use Prisma\Sif\Service\NotificationPhpMailerTransport;
final class WorkspaceAuditMailer {
    public $Host,$Port,$SMTPSecure,$SMTPAuth,$Username,$Password,$Helo,$Sender,$From,$Subject,$MessageID,$SMTPDebug,$Debugoutput,$AuthType;
    public array $SMTPOptions=[],$to=[['qa@prisma.cat','QA']],$reply=[['qa@prisma.cat','QA']],$cc=[],$bcc=[],$attachments=[];
    public int $calls=0;
    public function isSMTP():void{}
    public function getToAddresses():array{return $this->to;}
    public function getReplyToAddresses():array{return $this->reply;}
    public function getCcAddresses():array{return $this->cc;}
    public function getBccAddresses():array{return $this->bcc;}
    public function getAttachments():array{return $this->attachments;}
    public function send():bool{++$this->calls;return true;}
}
function check(bool $valid,string $label):void {if(!$valid)throw new RuntimeException($label);}
putenv('SIF_ENV=development');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@prisma.cat');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
$m=new WorkspaceAuditMailer;
check(!MailConfig::configureCourseChangeQa($m,'secretaria@prisma.cat','','qa@prisma.cat'),'UC071 runtime off');
check(!MailConfig::configureCur010Qa($m,'secretaria@prisma.cat','','qa@prisma.cat'),'CUR010 runtime off');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
foreach (['secretaria@prisma.cat','secretaria@formacio.prisma.cat'] as $sender) {
    $m=new WorkspaceAuditMailer;$m->From=$sender;
    $m->Subject='[DEV UC071] Prova';$m->MessageID='<uc071.'.str_repeat('a',64).'@prisma.cat>';
    check(MailConfig::configureCourseChangeQa($m,$sender,'old-secret','qa@prisma.cat'),'UC071 config');
    $ws=$sender==='secretaria@prisma.cat';
    check($m->SMTPAuth===!$ws && $m->Host===($ws?'smtp-relay.gmail.com':'formacio.prisma.cat'),'provider');
    check(!$ws || ($m->Password==='' && $m->Username==='' && $m->Sender===$sender),'no stale credentials');
    foreach (['reply'=>[['natural@example.test','']],'to'=>[['natural@example.test','']],'cc'=>[['extra@prisma.cat','']],'attachments'=>['pdf'],'Subject'=>'Arbitrary','MessageID'=>'wrong'] as $field=>$value) {
        $fake=clone $m;$fake->$field=$value;
        check(MailConfig::sendCourseChangeQa($fake,'qa@prisma.cat')==='blocked'&&$fake->calls===0,$field);
    }
    check(MailConfig::sendCourseChangeQa($m,'qa@prisma.cat')==='sent'&&$m->calls===1,'UC071 QA');
    $m->Subject='[DEV QA CUR010] Prova';
    check(MailConfig::configureCur010Qa($m,$sender,'old-secret','qa@prisma.cat'),'CUR010 config');
    check(MailConfig::sendCur010Qa($m,'qa@prisma.cat')==='sent'&&$m->calls===2,'CUR010 QA');
    check(MailConfig::send($m)===false&&$m->calls===2,'general SMTP disabled');
}
check(MailConfig::normalizeSmtpProfile('secretaria@prisma.cat||Secretaria')===['secretaria@prisma.cat','','Secretaria'],'Workspace profile');
check(MailConfig::normalizeSmtpProfile('secretaria@formacio.prisma.cat||Secretaria')===null,'Comvive password required');
check(MailConfig::normalizeSmtpProfile('secretaria@prisma.cat||Invalid|Extra')===null,'malformed rejected');
$config=['host'=>'smtp-relay.gmail.com','port'=>587,'security'=>'tls','smtp_auth'=>false,'username'=>'','password'=>'','from_email'=>'secretaria@prisma.cat'];
check(NotificationPhpMailerTransport::smtpConfigurationValid($config),'PAY relay valid');
foreach (['host'=>'example.test','port'=>25,'security'=>'ssl','smtp_auth'=>true,'password'=>'old','username'=>'old','from_email'=>'external@example.test'] as $key=>$value) {
    $bad=$config;$bad[$key]=$value;
    check(!NotificationPhpMailerTransport::smtpConfigurationValid($bad),'PAY rejects '.$key);
}
putenv('SIF_ENV=production');
check(!MailConfig::configureCur010Qa(new WorkspaceAuditMailer,'secretaria@prisma.cat','','qa@prisma.cat'),'production QA blocked');
echo "PASS Workspace/Comvive, UC071/CUR010, QA isolation, PAY relay settings; no network\n";
