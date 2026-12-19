<?php
declare(strict_types=1);

/** UC071 DEV-only transport for the private notice journal. Reuse the
 * original Secretaria credentials and PHPMailer, not its constructor that
 * discarded send()'s outcome. Never send to natural recipients in DEV. */
final class IntranetCourseChangeSmtp
{
    private function __construct(private array $profile,private string $qa,private string $dir,private string $signature,
        private ?Closure $canonicalTransport=null) {}

    private static function check(bool $valid):void
    {
        if (!$valid) throw new DomainException('REVIEW: course change DEV SMTP unavailable');
    }

    /** Fail before the notice journal claims an IN_FLIGHT delivery. */
    public static function open(PDO $web,Usuari $user):self
    {
        self::check(getenv('SIF_ENV')==='development'&&!$web->inTransaction()
            &&$web->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$web->query("SELECT DATABASE()='web_dev'")->fetchColumn()==1);
        $qa=strtolower(trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT')));
        self::check(filter_var($qa,FILTER_VALIDATE_EMAIL)!==false
            &&!in_array($qa,['inscripcions@formacio.prisma.cat','resguard.secretaria@formacio.prisma.cat','resguard.gestio@prisma.cat'],true));
        $dir=dirname(__DIR__).'/private/course-change-smtp';
        clearstatcache(true);
        self::check(realpath($dir)===$dir&&is_dir($dir)&&!is_link($dir)&&(fileperms($dir)&0077)===0);
        $q=$web->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
            AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
        self::check($q->execute(['autentificacioSecretaria']));
        $rows=$q->fetchAll(PDO::FETCH_COLUMN);
        self::check(count($rows)===1&&is_string($rows[0])&&strlen($rows[0])<=1024&&strpbrk($rows[0],"\r\n\0")===false);
        $p=explode('|',$rows[0]);self::check(count($p)===3);
        [$username,$password,$name]=$p;
        $username=trim($username);$name=trim($name);
        self::check(filter_var($username,FILTER_VALIDATE_EMAIL)!==false&&trim($password)!==''&&$name!=='');
        // Original private vendor and signature helper; no fallback to mail().
        $autoload=dirname(__DIR__).'/private/vendor/PHPMailerAutoload.php';
        self::check(is_file($autoload));
        require_once $autoload;
        require_once __DIR__.'/Text.php';
        require_once __DIR__.'/MailSMTPComvive.php';
        self::check(class_exists('PHPMailer'));
        $author=trim($user->getNom()->get().' '.$user->getCognom()->get());
        $department=trim($user->getDepart()->get());
        self::check($author!==''&&$department!=='');
        $signature=MailSMTPComvive::signatura(htmlspecialchars($author,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),
            htmlspecialchars($department,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'))->get();
        self::check(is_string($signature)&&trim($signature)!=='');
        return new self([$username,$password,$name],$qa,$dir,$signature);
    }

    /** Paid UC071 runs in the SIF owner process, without an Intranet session.
     * Reuse the canonical SIF QA SMTP transport and the original Secretaria
     * profile/signature. Do not copy or load the legacy PHPMailer installation.
     * The profile's office name is the signer when no live secretary exists. */
    public static function openForSif(PDO $web,string $receiptDir):self
    {
        self::check(getenv('SIF_ENV')==='development'&&!$web->inTransaction()
            &&$web->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$web->query("SELECT DATABASE()='web_dev'")->fetchColumn()==1);
        $qa=\Prisma\Sif\Service\CoursePaymentLegacySmtpProfile::deliveryDestination('development','');
        self::check(filter_var($qa,FILTER_VALIDATE_EMAIL)!==false
            &&!in_array($qa,['inscripcions@formacio.prisma.cat','resguard.secretaria@formacio.prisma.cat','resguard.gestio@prisma.cat'],true));
        clearstatcache(true);
        self::check(realpath($receiptDir)===$receiptDir&&is_dir($receiptDir)&&!is_link($receiptDir)&&(fileperms($receiptDir)&0077)===0);
        $profile=(new \Prisma\Sif\Service\DiscountSecretaryLegacySmtpProfile())->resolve($web,'development');
        $profile['env']='development';$profile['dev_test_recipient']=$qa;
        $mail=new \Prisma\Sif\Service\NotificationPhpMailerTransport($profile);
        require_once __DIR__.'/Text.php';
        require_once __DIR__.'/MailSMTPComvive.php';
        $name=trim((string)$profile['from_name']);
        self::check($name!=='');
        $signature=MailSMTPComvive::signatura(htmlspecialchars($name,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),'Secretaria')->get();
        self::check(is_string($signature)&&trim($signature)!=='');
        $deliver=static function(string $key,string $manifest,array $job,string $natural,string $signature)use($mail):string {
            return $mail->send(['to'=>$natural,'subject'=>'[UC071] '.$job['subject'],'html'=>$job['html'].$signature,
                'text'=>$job['text'],'attachments'=>[],'archive_payment_copy'=>false],
                'UC071|'.hash('sha256',$key.':'.$manifest));
        };
        return new self([],$qa,$receiptDir,$signature,$deliver);
    }

    /** Check all natural bindings before the outbox claims any delivery. */
    public function assertRecipients(array $recipients):void
    {
        foreach ($recipients as $natural) self::check(is_string($natural)&&filter_var($natural,FILTER_VALIDATE_EMAIL)!==false
            &&strtolower(trim($natural))!==$this->qa);
    }

    private static function validKey(string $key,string $manifest):void
    {
        self::check(preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}:(?:alumne|tutor-origen|inscripcions|resguard-alumne|resguard-tutor)$/D',$key)===1
            &&preg_match('/^[a-f0-9]{64}$/D',$manifest)===1);
    }

    /** Receipt store uses a stable lock, no PII, content or URL. Repeated
     * submission with an unresolved claim never sends again. */
    private function withLock(string $key,string $manifest,Closure $operation):mixed
    {
        self::validKey($key,$manifest);
        $base=$this->dir.'/'.hash('sha256',$key);
        $path=$base.'.lock';$old=umask(0077);
        try {$f=@fopen($path,'x+b');} finally {umask($old);}
        if ($f===false) {
            clearstatcache(true,$path);
            self::check(is_file($path)&&!is_link($path)&&(fileperms($path)&0077)===0);
            $f=@fopen($path,'r+b');
        }
        self::check($f!==false);
        try {
            self::check(flock($f,LOCK_EX|LOCK_NB));
            clearstatcache(true,$path);$a=fstat($f);$b=lstat($path);
            self::check(is_array($a)&&is_array($b)&&!is_link($path)&&($a['mode']&0170000)===0100000
                &&($a['mode']&0077)===0&&$a['dev']===$b['dev']&&$a['ino']===$b['ino']&&$a['nlink']===1);
            $this->syncDir();
            $file=$base.'.json';
            clearstatcache(true,$file);$state=null;
            if (is_file($file)) {
                self::check(!is_link($file)&&(fileperms($file)&0077)===0);
                $raw=@file_get_contents($file,false,null,0,4097);
                self::check(is_string($raw)&&strlen($raw)<=4096);
                $state=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
                self::check(is_array($state)&&($state['manifest']??null)===$manifest
                    &&($state['key_sha256']??null)===hash('sha256',$key));
            } else self::check(!file_exists($file)&&!is_link($file));
            return $operation($file,$state);
        } finally {fclose($f);}
    }

    private function syncDir():void
    {
        $h=@fopen($this->dir,'r');self::check($h!==false);
        try {self::check(function_exists('fsync')&&@fsync($h));} finally {fclose($h);}
    }

    private function save(string $file,array $state):void
    {
        $raw=json_encode($state,JSON_THROW_ON_ERROR);
        $tmp=$file.'.'.bin2hex(random_bytes(16)).'.tmp';
        $old=umask(0077);try {$h=@fopen($tmp,'xb');} finally {umask($old);}
        self::check($h!==false);
        try {
            self::check(chmod($tmp,0600)&&fwrite($h,$raw)===strlen($raw)&&fflush($h)
                &&function_exists('fsync')&&fsync($h));
            fclose($h);$h=null;
            self::check(rename($tmp,$file));
            $this->syncDir();
        } finally {if (is_resource($h)) fclose($h);if (is_file($tmp)) @unlink($tmp);}
    }

    /** Testable validation of the natural binding and DEV envelope. */
    public static function assertMessage(string $key,string $manifest,array $job,string $natural,string $qa):void
    {
        self::validKey($key,$manifest);
        self::check(filter_var($natural,FILTER_VALIDATE_EMAIL)!==false&&filter_var($qa,FILTER_VALIDATE_EMAIL)!==false
            &&strtolower(trim($natural))!==strtolower(trim($qa))
            &&($job['preview']??null)===false&&is_string($job['role']??null)&&str_ends_with($key,':'.$job['role'])
            &&is_string($job['subject']??null)&&trim($job['subject'])!==''&&strpbrk($job['subject'],"\r\n\0")===false
            &&is_string($job['html']??null)&&trim($job['html'])!==''&&is_string($job['text']??null));
    }

    public function send(string $key,string $manifest,array $job,string $natural):string
    {
        self::check(getenv('SIF_ENV')==='development'&&strtolower(trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT')))===$this->qa);
        self::assertMessage($key,$manifest,$job,$natural,$this->qa);
        $scope=hash('sha256',json_encode([$key,$manifest,$job,$natural,$this->qa,$this->signature],JSON_THROW_ON_ERROR));
        return $this->withLock($key,$manifest,function(string $file,?array $state)use($key,$manifest,$job,$natural,$scope):string {
            if ($state!==null) {
                self::check(($state['scope']??null)===$scope&&($state['status']??null)==='ACCEPTED'
                    &&is_string($state['receipt']??null)&&preg_match('/^[a-f0-9]{64}$/D',$state['receipt'])===1);
                return $state['receipt'];
            }
            $base=['key_sha256'=>hash('sha256',$key),'manifest'=>$manifest,'scope'=>$scope];
            // Persist a claim before SMTP. A crash here produces manual review,
            // not a second message, and never an invented success receipt.
            $this->save($file,$base+['status'=>'IN_FLIGHT']);
            if ($this->canonicalTransport!==null) {
                $ref=($this->canonicalTransport)($key,$manifest,$job,$natural,$this->signature);
                self::check(is_string($ref)&&trim($ref)!==''&&strlen($ref)<=120&&strpbrk($ref,"\r\n\0")===false);
                $receipt=hash('sha256','UC071_SIF_SMTP_ACCEPTED_V1:'.$ref.':'.$scope);
                $this->save($file,$base+['status'=>'ACCEPTED','receipt'=>$receipt]);
                return $receipt;
            }
            [$username,$password,$name]=$this->profile;
            $mail=new PHPMailer(true);
            $mail->isSMTP();$mail->CharSet='UTF-8';$mail->SMTPDebug=0;$mail->Host='prisma.cat';
            $mail->Port=587;$mail->SMTPSecure='tls';$mail->SMTPAuth=true;
            $mail->Username=$username;$mail->Password=$password;$mail->Timeout=20;
            self::check($mail->setFrom($username,$name)&&$mail->addReplyTo($username,$name)
                &&$mail->addAddress($this->qa,'QA DEV'));
            // The Message-ID is stable for manual SMTP reconciliation.
            $messageId='<uc071.'.hash('sha256',$key.':'.$manifest).'@prisma.cat>';
            $mail->MessageID=$messageId;$mail->Subject='[DEV UC071] '.$job['subject'];$mail->isHTML(true);
            $banner='<p>Simulació DEV · destinatari previst: '.htmlspecialchars($natural,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';
            $mail->Body=$banner.$job['html'].$this->signature;
            $mail->AltBody='Simulació DEV · destinatari previst: '.$natural."\n".$job['text'];
            self::check($mail->send()===true);
            $receipt=hash('sha256','UC071_SMTP_ACCEPTED_V1:'.$messageId.':'.$scope);
            $this->save($file,$base+['status'=>'ACCEPTED','receipt'=>$receipt]);
            return $receipt;
        });
    }

    /** Reconcile only the positive acceptance receipt written after send().
     * Unknown or interrupted outcomes are retained as manual review. */
    public function lookup(string $key,string $manifest):array
    {
        return $this->withLock($key,$manifest,static function(string $file,?array $state)use($key,$manifest):array {
            self::check(($state['status']??null)==='ACCEPTED'&&is_string($state['receipt']??null)
                &&preg_match('/^[a-f0-9]{64}$/D',$state['receipt'])===1);
            return ['key'=>$key,'manifest'=>$manifest,'accepted'=>true,'receipt'=>$state['receipt']];
        });
    }
}
