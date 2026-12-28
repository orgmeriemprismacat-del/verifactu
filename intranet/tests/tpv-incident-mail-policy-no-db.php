<?php
declare(strict_types=1);
require __DIR__.'/../app/MailConfig.php';
require __DIR__.'/../app/IntranetTpvIncident.php';
final class TpvTestMailer {
    public string $Host='formacio.prisma.cat', $SMTPSecure='tls', $Username='secretaria@formacio.prisma.cat', $From='secretaria@formacio.prisma.cat';
    public string $Subject='[DEV QA] Incidència Analitzador TPV · 0123456789abcdef';
    public bool $SMTPAuth=true;
    public int $Port=587,$sends=0;
    public array $to=[['qa@prisma.cat','QA']],$cc=[],$bcc=[],$attachments=[];
    public function getToAddresses():array{return $this->to;}
    public function getCcAddresses():array{return $this->cc;}
    public function getBccAddresses():array{return $this->bcc;}
    public function getAttachments():array{return $this->attachments;}
    public function send():bool{++$this->sends;return true;}
}
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
putenv('SIF_ENV=development');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@prisma.cat');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
$m=new TpvTestMailer;
check(IntranetTpvIncident::deliver([])['code']==='SMTP_RUNTIME_DISABLED','runtime blocked');
check(MailConfig::sendTpvIncidentQa($m,'qa@prisma.cat')==='blocked'&&$m->sends===0,'flag off');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
check(MailConfig::send($m)===false&&$m->sends===0,'global mail stays OFF');
check(MailConfig::sendTpvIncidentQa($m,'qa@prisma.cat')==='sent'&&$m->sends===1,'scoped runtime QA delivery');
foreach (['to'=>[['external@example.com','']], 'cc'=>[['other@prisma.cat','']], 'bcc'=>[['other@prisma.cat','']], 'attachments'=>[['a']], 'Host'=>'smtp-relay.gmail.com','SMTPSecure'=>'','Subject'=>'Other mail','From'=>'other@formacio.prisma.cat'] as $field=>$value) {
    $m=new TpvTestMailer;$m->$field=$value;
    check(MailConfig::sendTpvIncidentQa($m,'qa@prisma.cat')==='blocked'&&$m->sends===0,$field);
}
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=external@example.com');
check(IntranetTpvIncident::deliver([])['code']==='SMTP_QA_RECIPIENT_INVALID','invalid destination');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=');
check(IntranetTpvIncident::deliver([])['code']==='SMTP_QA_RECIPIENT_MISSING','missing destination');
// An explicit private QA mailbox survives an empty process placeholder.
require __DIR__.'/../app/IntranetRuntimeEnvironment.php';
$private=tempnam(sys_get_temp_dir(),'tpv-qa-');
try {
    file_put_contents($private,"SIF_ENV=development\nSIF_DEV_SMTP_TEST_RECIPIENT=\"qa@prisma.cat\"\nSIF_NOTIFICATION_SMTP_ENABLED=0\n");
    check(IntranetRuntimeEnvironment::load($private),'private runtime load');
    check(MailConfig::tpvIncidentQaRecipient()==='qa@prisma.cat','private QA mailbox survives empty placeholder');
    check(getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1','process SMTP enable precedence preserved');
} finally {unlink($private);}
putenv('SIF_ENV=production');
check(MailConfig::tpvIncidentQaRecipient()===null,'PROD blocked');
echo "PASS scoped incident SMTP runtime policy; generic send remains OFF; no real SMTP\n";
