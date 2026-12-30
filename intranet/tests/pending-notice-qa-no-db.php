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
    public $CharSet, $Timeout, $Body;
    public string $reply='qa@prisma.cat';
    public function msgHTML(string $html):void { $this->Body=$html; }
    public function setFrom($from,$name,$auto):bool { $this->From=$from; return true; }
    public function addReplyTo($address,$name):bool { $this->reply=$address; return true; }
    public function addAddress($address,$name):bool { $this->address=$address; return true; }
    public function isSMTP(): void {}
    public function getToAddresses(): array { return [[$this->address,'']]; }
    public function getReplyToAddresses(): array { return [[$this->reply,'']]; }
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
// Isolate state files and use the real pair orchestration with a fake transport.
$private=sys_get_temp_dir().'/cur012-pair-'.bin2hex(random_bytes(8));
$directory=$private.'/cur012';
mkdir($private,0700);
mkdir($directory,0700);
try {
    $method=new ReflectionMethod(PendingNoticeQa::class,'deliverPair');
    $message=['recipient'=>'qa@prisma.cat','course'=>'ABC','edition_year'=>2027,'edition_month'=>'01',
        'subject'=>'Curs de prova','body_text'=>'Prova','body_html'=>'<p>Prova</p>',
        'payment'=>['requires_staff_review'=>false,'append_payment_instructions'=>false]]+$draft;
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='NOT_SENT');
    $mails=[];
    $factory=static function() use (&$mails) {
        $mailer=new Cur012FakeMailer();
        $mailer->address=$mailer->reply='unset@example.org';
        $mails[]=$mailer;
        return $mailer;
    };
    $pair=static fn(callable $make)=>$method->invoke(null,$message,$directory,'qa@prisma.cat','secretaria@prisma.cat','','Secretaria',$make);
    verify012($pair(static function() use ($factory,&$mails) {
        if (count($mails)===1) throw new RuntimeException('fixture notice unavailable');
        return $factory();
    })==='mailer');
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='NOTICE_PENDING');
    verify012($mails[0]->calls===1 && str_contains($mails[0]->Subject,'Resguard'));
    verify012($pair($factory)==='sent' && count($mails)===2 && $mails[1]->calls===1);
    verify012(str_contains($mails[1]->Subject,'Alumne') && $mails[1]->address==='qa@prisma.cat'
        && str_contains($mails[1]->Body,'avis-legal') && str_contains($mails[0]->Body,'<p>Prova</p>'));
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='SENT');
    verify012($pair($factory)==='duplicate' && array_sum(array_column($mails,'calls'))===2);
    $key=IntranetPendingNoticeQaState::key($message);
    // Legacy notice-first claims are completed by sending only the missing copy.
    unlink($directory.'/'.$key.'.copy-first');
    unlink($directory.'/'.$key.'.copy.state');
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='COPY_PENDING');
    verify012($pair($factory)==='sent' && count($mails)===3 && str_contains($mails[2]->Subject,'Resguard'));
    file_put_contents($directory.'/'.$key.'.copy.state','');
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='REVIEW' && $pair($factory)==='review');
    unlink($directory.'/'.$key.'.notice.state');
    file_put_contents($directory.'/'.$key.'.copy.state','sent');
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='REVIEW' && $pair($factory)==='review');
    // A copy blocked before SMTP must never attempt the student.
    unlink($directory.'/'.$key.'.copy.state');
    verify012($pair(static fn()=>throw new RuntimeException('fixture copy unavailable'))==='copy_blocked');
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='NOT_SENT' && count($mails)===3);
} finally {
    foreach (glob($directory.'/*') as $path) unlink($path);
    rmdir($directory);
    verify012(IntranetPendingNoticeQaState::read($message,$private)==='NOT_SENT');
    rmdir($private);
}
putenv('SIF_ENV=production');
verify012(MailConfig::sendCur012Qa($fake,'qa@prisma.cat')==='blocked' && $fake->calls===1);
echo "CUR012 QA preview + transport PASS\n";

