<?php
declare(strict_types=1);
// Isolated CLI process. No network, runtime settings or real recipients.
require_once __DIR__.'/../app/PendingNoticeQa.php';
function verify012(bool $ok):void {
    if (!$ok) throw new LogicException('CUR012 QA regression');
}
$draft=['id_insc'=>12,'recipient'=>'student@example.org'];
$batch=str_repeat('a',48);
$preview=['batch'=>$batch,'expires'=>time()+100,'versions'=>[12=>hash('sha256',serialize($draft))]];
verify012(PendingNoticeQa::matches($preview,$batch,12,$draft));
verify012(!PendingNoticeQa::matches($preview,$batch,13,$draft));
verify012(!PendingNoticeQa::matches($preview,str_repeat('b',48),12,$draft));
verify012(!PendingNoticeQa::matches($preview,$batch,12,['recipient'=>'changed@example.org']+$draft));
verify012(!PendingNoticeQa::matches(['expires'=>time()-1]+$preview,$batch,12,$draft));
final class Cur012FakeMailer {
    public $Subject='[DEV QA CUR012] Alumne · Curs', $From='secretaria@prisma.cat';
    public $Port,$SMTPSecure,$SMTPDebug,$Debugoutput,$AuthType,$Host,$SMTPAuth,$Username,$Password,$Helo,$Sender;
    public string $address='qa@prisma.cat';
    public int $calls=0;
    public function isSMTP(): void {}
    public function getToAddresses(): array { return [[$this->address,'']]; }
    public function getReplyToAddresses(): array { return [['qa@prisma.cat','']]; }
    public function getCcAddresses(): array { return []; }
    public function getBccAddresses(): array { return []; }
    public function getAttachments(): array { return []; }
    public function send(): bool { $this->calls++; return true; }
}
$_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
putenv('SIF_ENV=development');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@prisma.cat');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
$fake=new Cur012FakeMailer();
verify012(MailConfig::sendCur012Qa($fake,'qa@prisma.cat')==='blocked');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
verify012(MailConfig::configureTpvIncidentQa($fake,$fake->From,'',$fake->From,'qa@prisma.cat'));
verify012(MailConfig::sendCur012Qa($fake,'qa@prisma.cat')==='sent');
$fake->address='student@example.org';
verify012(MailConfig::sendCur012Qa($fake,'qa@prisma.cat')==='blocked');
$fake->address='qa@prisma.cat';
putenv('SIF_ENV=production');
verify012(MailConfig::sendCur012Qa($fake,'qa@prisma.cat')==='blocked' && $fake->calls===1);
echo "CUR012 QA preview + transport PASS\n";
