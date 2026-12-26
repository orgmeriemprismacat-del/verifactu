<?php
// Proves sense xarxa: substitució de constants només en una còpia temporal.
$source = file_get_contents(__DIR__.'/../app/MailConfig.php');
$source = str_replace('const TEST_SEND_ENABLED = false;', 'const TEST_SEND_ENABLED = true;', $source);
$source = str_replace('const TEST_RECIPIENTS = array();', "const TEST_RECIPIENTS = array('prova@prisma.cat');", $source);
$tmp = tempnam(sys_get_temp_dir(), 'mail-policy-');
file_put_contents($tmp, $source);
require $tmp;
unlink($tmp);
class FakeMailer {
    public $Host = 'formacio.prisma.cat';
    public $to = array(array('prova@prisma.cat',''));
    public $cc = array(); public $bcc = array(); public $calls = 0;
    public function getToAddresses(){return $this->to;}
    public function getCcAddresses(){return $this->cc;}
    public function getBccAddresses(){return $this->bcc;}
    public function send(){++$this->calls;return true;}
}
foreach (array('development','test','preproduction','production','unknown','') as $env) {
    putenv('SIF_ENV='.$env); $m=new FakeMailer();
    $expected=in_array($env,array('development','test','preproduction'),true);
    if (MailConfig::send($m)!==$expected || $m->calls!==(int)$expected) throw new Exception('environment');
}
putenv('SIF_ENV=development');
foreach(array('to','cc','bcc') as $field){$m=new FakeMailer();$m->$field[]=array('external@example.org','');if(MailConfig::send($m)||$m->calls)throw new Exception($field);}
$m=new FakeMailer();$m->to=array();if(MailConfig::send($m)||$m->calls)throw new Exception('empty');
$m=new FakeMailer();$m->Host='smtp-relay.gmail.com';if(MailConfig::send($m)||$m->calls)throw new Exception('workspace');
$m=new FakeMailer();$m->Host='unknown';if(MailConfig::send($m)||$m->calls)throw new Exception('host');
echo "12 casos OK\n";
