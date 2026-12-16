<?php
// CLI only. Exact extracted methods, fake DB and mail. No network or production config.
if (PHP_SAPI !== 'cli') { exit(2); }
error_reporting(E_ALL);
set_error_handler(static function ($s,$m,$f,$l) { throw new ErrorException($m,0,$s,$f,$l); });
require_once __DIR__.'/../app/IntranetCertificateReadGuard.php';
require_once __DIR__.'/../app/IntranetCommunicateReadGuard.php';
$n=0;
function certMailCheck(bool $ok): void { global $n; if (!$ok) throw new RuntimeException('Failed case '.($n+1)); ++$n; }
foreach ([['test@example.org',true],['name+tag@example.org',true],['',false],[' ',false],[null,false],[[],false],[42,false],['bad-address',false],["test@example.org\nBcc: other@example.org",false],['a@example.org,b@example.org',false]] as [$v,$ok]) certMailCheck(IntranetCertificateReadGuard::validEmail($v)===$ok);
foreach ([[['test@example.org','secret','Secretaria'],true],[['test@example.org','secret','Secretaria','extra'],true],[null,false],[[],false],['text',false],[['test@example.org'],false],[['test@example.org','secret'],false],[['bad','secret','Secretaria'],false],[['test@example.org','','Secretaria'],false],[['test@example.org',null,'Secretaria'],false],[['test@example.org','secret',' '],false],[['test@example.org','secret',[]],false],[[1=>'secret',2=>'Secretaria'],false]] as [$v,$ok]) certMailCheck(IntranetCertificateReadGuard::validSmtpTuple($v)===$ok);
if (in_array('--guard-only',$argv,true)) { echo "PASS $n guard cases\n"; exit(0); }
class CertMailStmt {
    private array $targets=[];
    public function __construct(private array $spec) {}
    public function bind_param($types,&...$params) { return $this->spec['param'] ?? true; }
    public function execute() { return $this->spec['execute'] ?? true; }
    public function store_result() { return $this->spec['store'] ?? true; }
    public function num_rows() { return $this->spec['count'] ?? 1; }
    public function bind_result(&...$targets) { $this->targets=$targets; return $this->spec['bind'] ?? true; }
    public function fetch() {
        if (array_key_exists('fetch',$this->spec)) return $this->spec['fetch'];
        foreach ($this->targets as $i=>&$target) { $target=$this->spec['row'][$i]; }
        return true;
    }
}
class LegacyConnexioWeb {
    public static array $queue=[];
    public static array $prepared=[];
    public static int $disconnected=0;
    public static int $affected=1;
    private $active=null;
    public function connectarBD() {}
    public function prepare($sql) {
        if ($this->active!==null || !self::$queue) throw new RuntimeException('Unexpected prepare');
        self::$prepared[]=$sql;
        $spec=array_shift(self::$queue);
        if ($spec===false) return false;
        return $this->active=new CertMailStmt($spec);
    }
    public function closeStmt() { $this->active=null; }
    public function desconectarBD() { ++self::$disconnected; }
    public function affectedRows() { return self::$affected; }
}
class Date {
    public function __construct($date) {}
    public function getDataLlarga(){return '31 de gener de 2026';}
    public function getPronomEl(){return 'el ';}
}
class CertMailUser {
    public function getNom(){return $this;}
    public function getCognom(){return $this;}
    public function getDepart(){return $this;}
    public function get(){return 'QA';}
}
class MailSMTPComvive {
    public static array $results=[];
    public static int $calls=0;
    private bool $sent;
    public function __construct(...$args) {
        if (!self::$results) throw new RuntimeException('Unexpected mail');
        ++self::$calls;
        $this->sent=array_shift(self::$results);
    }
    public function wasSent():bool{return $this->sent;}
}
function certMailRun($obj,array $queue,array $mail,int $affected,int $expected,string $stage,int $calls,array $sql):void {
    LegacyConnexioWeb::$queue=$queue;
    LegacyConnexioWeb::$prepared=[];
    LegacyConnexioWeb::$disconnected=0;
    LegacyConnexioWeb::$affected=$affected;
    MailSMTPComvive::$results=$mail;
    MailSMTPComvive::$calls=0;
    try {
        $result=$obj->sendMsgAvisCursosCertificat(42);
        certMailCheck($expected===0 && str_contains($result,'S\'ha enviat'));
    } catch (Exception $e) {
        if ($expected===0 || $e->getCode()!==$expected) throw $e;
        certMailCheck($stage==='' || $e->getMessage()===$stage);
    }
    certMailCheck(MailSMTPComvive::$calls===$calls);
    certMailCheck(LegacyConnexioWeb::$prepared===$sql);
    certMailCheck(LegacyConnexioWeb::$disconnected===1+(int)in_array('auth',$sql,true));
}
$student=array_fill(0,40,null);
foreach ([0=>2026,1=>'01',2=>'CURS',3=>'A',4=>'Nom',5=>'Cognoms',7=>'student@example.org'] as $k=>$v) $student[$k]=$v;
$course=['Curs','2026-01-01','2026-01-31',30,1];
$auth=['sender@example.org|synthetic-secret|Secretaria'];
$ok=[['row'=>$student],['row'=>$course],['row'=>$auth]];
foreach (['Intranet.php','IntranetProva.php'] as $i=>$file) {
    $source=file_get_contents(__DIR__.'/../app/'.$file);
    token_get_all($source,TOKEN_PARSE);
    $bodies='';
    foreach (['sendMsgAvisCursosCertificat','__getAuthSMTP'] as $name) {
        $a=strpos($source,'function '.$name.'(');
        $b=$a===false?false:strpos($source,"\n\t}",$a);
        if ($a===false || $b===false) throw new RuntimeException('Missing method '.$name);
        $body=substr($source,$a,$b+3-$a);
        foreach (["require_once __DIR__ . '/IntranetCertificateReadGuard.php';","require_once __DIR__ . '/IntranetCommunicateReadGuard.php';","require_once dirname(__DIR__) . '/app/MailSMTPComvive.php';"] as $require) {
            $body=str_replace($require,'',$body);
        }
        $bodies.='public '.$body."\n";
    }
    $class='CertMailCandidate'.$i;
    eval('class '.$class.' { private $consultesBD_Web=["buscarInfoMostraInfo"=>"student","buscarCursSegEd"=>"course","buscarParam"=>"auth","updCorreuInfoCertificat"=>"mark"]; private $colors_destacats=["msgDestacatCorreu1"=>"#000"]; private $usuari; public function __construct(){$this->usuari=new CertMailUser();} public function assertAcademicEnrollmentAvailable($id){} public function getAuthSMTP_Secretaria(){return $this->__getAuthSMTP("auth");} '.$bodies.' }');
    $o=new $class();
    certMailRun($o,[...$ok,[]],[true,true],1,0,'',2,['student','course','auth','mark']);
    certMailRun($o,[...$ok,[]],[true,true],0,4425,'CERTIFICATE_SENT_STATUS_NOT_CONFIRMED',2,['student','course','auth','mark']);
    certMailRun($o,[...$ok,['execute'=>false]],[true,true],1,4425,'CERTIFICATE_SENT_STATUS_NOT_CONFIRMED',2,['student','course','auth','mark']);
    certMailRun($o,$ok,[false],1,4425,'CERTIFICATE_ARCHIVE_SMTP_NOT_CONFIRMED',1,['student','course','auth']);
    certMailRun($o,$ok,[true,false],1,4425,'CERTIFICATE_STUDENT_SMTP_NOT_CONFIRMED',2,['student','course','auth']);
    certMailRun($o,[['count'=>0]],[],1,4421,'',0,['student']);
    $bad=$student; $bad[7]=null;
    certMailRun($o,[['row'=>$bad]],[],1,4421,'',0,['student']);
    $badCourse=$course; $badCourse[2]='0000-00-00';
    certMailRun($o,[['row'=>$student],['row'=>$badCourse]],[],1,4423,'',0,['student','course']);
    certMailRun($o,[['row'=>$student],['row'=>$course],['row'=>['bad']]],[],1,4375,'',0,['student','course','auth']);
    certMailRun($o,[['row'=>$student],['row'=>$course],['count'=>2]],[],1,4375,'',0,['student','course','auth']);
}
$wrapper=file_get_contents(__DIR__.'/../app/MailSMTPComvive.php');
token_get_all($wrapper,TOKEN_PARSE);
certMailCheck(str_contains($wrapper,'$this->sent = $this->mailer->send() === true;'));
certMailCheck(str_contains($wrapper,'public function wasSent(): bool'));
restore_error_handler();
echo "PASS $n checks (exact extracted methods, fake BD/SMTP, structural wrapper check)\n";
