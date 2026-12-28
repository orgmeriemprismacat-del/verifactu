<?php
declare(strict_types=1);
require __DIR__.'/../app/MailConfig.php';
require __DIR__.'/../app/IntranetTpvIncident.php';
final class TpvTestMailer {
    public string $Host='formacio.prisma.cat', $SMTPSecure='tls', $Username='secretaria@formacio.prisma.cat', $From='secretaria@formacio.prisma.cat';
    public string $Subject='[DEV QA] Incidència Analitzador TPV · 0123456789abcdef';
    public string $Password='test-only',$Sender='',$Helo='',$Debugoutput='',$AuthType='';
    public int $SMTPDebug=0;
    public array $SMTPOptions=[];
    public function isSMTP():void{}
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
// Classified subjects still use the same fixed FAC001 prefix and reference.
foreach (['Registrat al SIF','Evidència pendent','Només a GESTIÓ','Possible coincidència','No registrat','Pendent','Discrepància','Duplicat','No comprovat','Per revisar','Ignorat'] as $label) {
    $m=new TpvTestMailer;
    $m->Subject='[DEV QA] Incidència Analitzador TPV · '.$label.' · 0123456789abcdef';
    check(MailConfig::sendTpvIncidentQa($m,'qa@prisma.cat')==='sent'&&$m->sends===1,'classified subject');
}
$m=new TpvTestMailer;$m->Subject='[DEV QA] Incidència Analitzador TPV · arbitrary · 0123456789abcdef';
check(MailConfig::sendTpvIncidentQa($m,'qa@prisma.cat')==='blocked'&&$m->sends===0,'arbitrary status rejected');
// Workspace relay is restricted to this manual DEV QA channel, never the generic mail path.
$workspace=new TpvTestMailer;
$workspace->From='secretaria@prisma.cat';
check(!MailConfig::configure($workspace,$workspace->From,'',$workspace->From),'generic Workspace remains disabled');
check(MailConfig::configureTpvIncidentQa($workspace,$workspace->From,'',$workspace->From,'qa@prisma.cat'),'Workspace QA configure');
check($workspace->Host==='smtp-relay.gmail.com'&&$workspace->SMTPAuth===false&&$workspace->Password===''&&$workspace->Username===''&&$workspace->Port===587&&$workspace->SMTPSecure==='tls'&&$workspace->Sender===$workspace->From,'Workspace IP relay config');
check(MailConfig::send($workspace)===false&&$workspace->sends===0,'global Workspace mail stays OFF');
check(MailConfig::sendTpvIncidentQa($workspace,'qa@prisma.cat')==='sent'&&$workspace->sends===1,'scoped Workspace QA delivery');
foreach (['Host'=>'formacio.prisma.cat','SMTPAuth'=>true,'Username'=>'secretaria@prisma.cat','Password'=>'wrong','Sender'=>'other@prisma.cat','Helo'=>'other.example','to'=>[['external@example.com','']],'cc'=>[['other@prisma.cat','']],'bcc'=>[['other@prisma.cat','']],'attachments'=>['a'],'Subject'=>'Other mail','SMTPSecure'=>''] as $field=>$value) {
    $copy=clone $workspace;$copy->sends=0;$copy->$field=$value;
    check(MailConfig::sendTpvIncidentQa($copy,'qa@prisma.cat')==='blocked'&&$copy->sends===0,'Workspace denial '.$field);
}
check(!MailConfig::configureTpvIncidentQa($workspace,'secretaria@prisma.cat','','other@prisma.cat','qa@prisma.cat'),'wrong sender');
check(!MailConfig::configureTpvIncidentQa($workspace,'secretaria@prisma.cat','','secretaria@prisma.cat','other@prisma.cat'),'wrong QA');
$comvive=new TpvTestMailer;
check(MailConfig::configureTpvIncidentQa($comvive,$comvive->From,'test-only',$comvive->From,'qa@prisma.cat')&&$comvive->SMTPAuth===true&&$comvive->Host==='formacio.prisma.cat','Comvive QA configure');
check(!MailConfig::configureTpvIncidentQa($comvive,$comvive->From,'',$comvive->From,'qa@prisma.cat'),'Comvive password required');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
check(!MailConfig::configureTpvIncidentQa($workspace,$workspace->From,'',$workspace->From,'qa@prisma.cat')&&MailConfig::sendTpvIncidentQa($workspace,'qa@prisma.cat')==='blocked','Workspace runtime off');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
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

/** Exercise exact profile lookup outcomes without MySQL or sending mail. */
final class TpvProfileReader {
    private int $index=0;
    private mixed $value;
    public bool $closed=false;
    public function __construct(private array $rows,private bool $queryOk=true){}
    public function connectarBD():void{}
    public function prepare(string $sql):self {
        check(str_contains($sql,'WHERE TIPUS=?')&&str_contains($sql,'DATAI<=CURRENT_TIMESTAMP'),'original key and validity');
        return $this;
    }
    public function bind_param(string $type,string &$key):bool{return $type==='s'&&$key==='autentificacioSecretaria';}
    public function execute():bool{return $this->queryOk;}
    public function bind_result(mixed &$value):bool{$this->value=&$value;return true;}
    public function fetch():?bool{
        if(!array_key_exists($this->index,$this->rows))return null;
        $this->value=$this->rows[$this->index++];
        return true;
    }
    public function desconectarBD():void{$this->closed=true;}
}
$lookup=new ReflectionMethod(IntranetTpvIncident::class,'readSecretariatProfile');
foreach ([
    [[],true,'SMTP_PROFILE_MISSING'],
    [['secretaria@formacio.prisma.cat|test-only|Secretaria','secretaria@formacio.prisma.cat|test-only|Secretaria'],true,'SMTP_PROFILE_AMBIGUOUS'],
    [['secretaria@example.com|test-only|Secretaria'],true,'SMTP_PROFILE_INVALID'],
    [['secretaria@formacio.prisma.cat||Secretaria'],true,'SMTP_PROFILE_INVALID'],
    [['bad'],true,'SMTP_PROFILE_INVALID'],
    [[],false,'SMTP_PROFILE_QUERY'],
] as [$rows,$ok,$expected]) {
    $reader=new TpvProfileReader($rows,$ok);
    check($lookup->invoke(null,fn()=>$reader)===['code'=>$expected]&&$reader->closed,$expected);
}
$reader=new TpvProfileReader(['secretaria@formacio.prisma.cat|test-only|Secretaria']);
check($lookup->invoke(null,fn()=>$reader)===['auth'=>['secretaria@formacio.prisma.cat','test-only','Secretaria']]&&$reader->closed,'unique authorized profile');
$reader=new TpvProfileReader(['secretaria@prisma.cat||Secretaria']);
check($lookup->invoke(null,fn()=>$reader)===['auth'=>['secretaria@prisma.cat','','Secretaria']]&&$reader->closed,'migrated Workspace profile without password');
$reader=new TpvProfileReader(['secretaria@prisma.cat|obsolete-not-used|Secretaria']);
check($lookup->invoke(null,fn()=>$reader)===['auth'=>['secretaria@prisma.cat','','Secretaria']]&&$reader->closed,'never use legacy password for Workspace');
check($lookup->invoke(null,fn()=>throw new RuntimeException('private connection error'))===['code'=>'SMTP_PROFILE_CONNECTION'],'connection diagnostic');
echo "PASS SMTP Secretariat profile diagnostics; no secrets or SMTP transport used\n";
