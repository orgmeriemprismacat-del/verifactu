<?php
declare(strict_types=1);

// Executes the production adapter in a temporary fixture with a recording
// PHPMailer substitute. This test opens no sockets and sends no email.
require dirname(__DIR__).'/src/Service/NotificationMailTransportInterface.php';
$tmp=sys_get_temp_dir().'/discount-mail-transport-'.bin2hex(random_bytes(8));
mkdir($tmp.'/src/Service',0700,true);
mkdir($tmp.'/vendor/phpmailer/src',0700,true);
copy(dirname(__DIR__).'/src/Service/NotificationPhpMailerTransport.php',$tmp.'/src/Service/NotificationPhpMailerTransport.php');
file_put_contents($tmp.'/vendor/phpmailer/src/Exception.php','<?php');
file_put_contents($tmp.'/vendor/phpmailer/src/SMTP.php','<?php');
file_put_contents($tmp.'/vendor/phpmailer/src/PHPMailer.php', <<<'PHP'
<?php
namespace PHPMailer\PHPMailer;
#[\AllowDynamicProperties]
final class PHPMailer {
    public const ENCRYPTION_SMTPS='ssl',ENCRYPTION_STARTTLS='tls',ENCODING_BASE64='base64';
    public static array $instances=[];
    public static int $sends=0;
    public array $addresses=[],$replies=[],$files=[];
    public function __construct(bool $exceptions){self::$instances[]=$this;}
    public function isSMTP():void{}
    public function setFrom(string $email,string $name):void{$this->from=[$email,$name];}
    public function addAddress(string $email,string $name=''):void{$this->addresses[]=[$email,$name];}
    public function addReplyTo(string $email,string $name=''):void{$this->replies[]=[$email,$name];}
    public function isHTML(bool $html):void{$this->html=$html;}
    public function addStringAttachment(string $bytes,string $name,string $encoding,string $mime):void{$this->files[]=[$bytes,$name,$encoding,$mime];}
    public function send():bool{self::$sends++;return true;}
    public function getLastMessageID():string{return $this->MessageID;}
}
PHP);
$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function refuses(callable $f,string $label):void{
    $before=\PHPMailer\PHPMailer\PHPMailer::$sends;
    try{$f();}catch(Throwable $e){check(\PHPMailer\PHPMailer\PHPMailer::$sends===$before,$label);return;}
    throw new RuntimeException('Expected refusal: '.$label);
}
try {
    require $tmp.'/src/Service/NotificationPhpMailerTransport.php';
    $config=['env'=>'production','host'=>'smtp.example.test','username'=>'synthetic','password'=>'synthetic',
        'from_email'=>'secretaria@example.test','from_name'=>'Secretaria','reply_to'=>'fallback@example.test','security'=>'tls'];
    $message=['to'=>'student@example.test','to_name'=>'Alumne Prova','reply_to'=>'secretaria@example.test',
        'reply_to_name'=>'Secretaria','subject'=>'Inscripció al curs Prova','html'=>'<p>Prova</p>','text'=>'Prova','attachments'=>[]];
    $transport=new \Prisma\Sif\Service\NotificationPhpMailerTransport($config);
    $id=$transport->send($message,'ALUMNE-1');
    $mail=\PHPMailer\PHPMailer\PHPMailer::$instances[0];
    check($mail->addresses===[['student@example.test','Alumne Prova']],'Production student To and display name');
    check($mail->replies===[['secretaria@example.test','Secretaria']],'Message Reply-To overrides fallback');
    check($mail->Subject===$message['subject']&&$mail->Body===$message['html']&&$mail->AltBody===$message['text'],'Both alternatives and exact subject forwarded');
    check($mail->files===[],'Private evidence is not attached');
    check($id==='<'.hash('sha256','ALUMNE-1').'@example.test>','Stable per-intent Message-ID');
    $resguard=array_replace($message,['to'=>'resguard.secretaria@formacio.prisma.cat','to_name'=>'Secretaria',
        'reply_to'=>'student@example.test','reply_to_name'=>'Alumne Prova']);
    $second=$transport->send($resguard,'SECRETARIA-1');
    $copy=\PHPMailer\PHPMailer\PHPMailer::$instances[1];
    check($copy->addresses===[['resguard.secretaria@formacio.prisma.cat','Secretaria']],'Independent original resguard destination');
    check($copy->replies===[['student@example.test','Alumne Prova']],'Secretariat can reply to the student');
    check($second!==$id,'Student and Secretariat have separate message identities');
    $qa=new \Prisma\Sif\Service\NotificationPhpMailerTransport(array_replace($config,['env'=>'development','dev_test_recipient'=>'qa@example.test']));
    foreach([$message,$resguard] as $i=>$one){
        $qa->send($one,'QA-'.$i);
        $last=\PHPMailer\PHPMailer\PHPMailer::$instances[array_key_last(\PHPMailer\PHPMailer\PHPMailer::$instances)];
        check($last->addresses===[['qa@example.test','']]&&$last->replies===[['qa@example.test','']],'DEV To and Reply-To stay in configured QA inbox');
        check($last->Subject==='[DEV] '.$one['subject']&&str_contains($last->AltBody,$one['to']),'DEV subject and intended-recipient audit marker');
    }
    $fallback=$message;unset($fallback['reply_to'],$fallback['reply_to_name']);
    $transport->send($fallback,'FALLBACK');
    $last=\PHPMailer\PHPMailer\PHPMailer::$instances[array_key_last(\PHPMailer\PHPMailer\PHPMailer::$instances)];
    check($last->replies===[['fallback@example.test','']],'Existing composers retain configuration Reply-To fallback');
    foreach(['to_name', 'reply_to_name','reply_to'] as $field){
        refuses(fn()=>$transport->send(array_replace($message,[$field=>"bad\r\nBcc: other@example.test"]),'INJECT'),$field.' injection cannot send');
    }
    refuses(fn()=>new \Prisma\Sif\Service\NotificationPhpMailerTransport(array_replace($config,['env'=>'development'])),'DEV requires explicit QA inbox');
    check(\PHPMailer\PHPMailer\PHPMailer::$sends===5,'Only five intended simulated sends occurred');
    echo 'discount-mail-transport-pure: '.$checks." PASS / 0 FAIL\n";
}finally{
    foreach(['Exception.php','SMTP.php','PHPMailer.php'] as $file)@unlink($tmp.'/vendor/phpmailer/src/'.$file);
    @unlink($tmp.'/src/Service/NotificationPhpMailerTransport.php');
    foreach(['/vendor/phpmailer/src','/vendor/phpmailer','/vendor','/src/Service','/src',''] as $dir)@rmdir($tmp.$dir);
}
