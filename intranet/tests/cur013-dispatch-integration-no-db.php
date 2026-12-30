<?php
declare(strict_types=1);

/**
 * Full service path using a disposable private directory. Production code is
 * copied verbatim; only MySQL and PHPMailer/network are replaced by fixtures.
 * Run in an isolated CLI PHP process, never against a hosting runtime.
 */
function checkCur013(bool $ok, string $point): void {
    if (!$ok) throw new LogicException('CUR013 integration: '.$point);
}
function removeCur013Fixture(string $dir): void {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($dir);
}
$fixture = sys_get_temp_dir().'/cur013-dispatch-'.bin2hex(random_bytes(12));
mkdir($fixture,0700);
try {
    mkdir($fixture.'/app',0700);
    mkdir($fixture.'/private/vendor',0700,true);
    mkdir($fixture.'/public',0700);
    foreach (['PendingCourseNotices.php','PendingCourseDelivery.php','MailConfig.php','IntranetPrivateDependencies.php','IntranetPrivateFilePaths.php','PendingCourseNoticeHistory.php','IntranetPendingCourseMailComposer.php','MailSMTPComvive.php','Text.php'] as $name) {
        checkCur013(copy(__DIR__.'/../app/'.$name,$fixture.'/app/'.$name),'copy');
    }
    file_put_contents($fixture.'/app/ConnexioWeb.php', <<<'FAKEPHP'
<?php
final class ConnexioWeb {
    public static array $people = [];
    public static string $profile='secretaria@prisma.cat||Secretaria';
    public static bool $mutateDuringProfile = false;
    private array $rows=[];
    private array $refs=[];
    private array $columns=[];
    private array $params=[];
    public function connectarBD(): void {}
    public function desconectarBD(): void {}
    public function closeStmt(): void { $this->refs=[]; }
    public function prepare(string $sql): self {
        if (!str_starts_with($sql,'SELECT ')) throw new LogicException('Unexpected writer');
        $this->refs=[];$this->params=[];
        if (str_contains($sql,'FROM params')) {
            $this->columns=['VALOR'];
            $this->rows=self::$profile!==''?[['VALOR'=>self::$profile]]:[];
            if (self::$mutateDuringProfile) {
                self::$people[0]['CORREU']='changed@example.org';
                self::$mutateDuringProfile=false;
            }
        } elseif (str_contains($sql,'inscripcions')) {
            $this->columns=['ANY','MES','CURS','NOM_CURS','DATAI','PAGAMENT','ENTITAT','ID','NOM','COGNOMS','CORREU','DATA_INSC','avisat'];
            $this->rows=array_values(array_filter(self::$people,fn($p)=>isset($p['ID'])));
        } else {
            $this->columns=['ANY','MES','CURS','DNI','NOM','COGNOMS','CORREU'];
            $this->rows=array_values(array_filter(self::$people,fn($p)=>isset($p['DNI'])));
        }
        return $this;
    }
    public function bind_param(string $types,&...$args): bool { $this->params=$args;return true; }
    public function execute(): bool { return true; }
    public function bind_result(&...$refs): bool { $this->refs=$refs;return count($refs)===count($this->columns); }
    public function fetch(): ?bool {
        while ($row=array_shift($this->rows)) {
            if (count($this->params)===3 && array_map('strval',[$row['ANY'],$row['MES'],$row['CURS']])!==array_map('strval',$this->params)) continue;
            foreach ($this->columns as $i=>$col) $this->refs[$i]=$row[$col]??null;
            return true;
        }
        return null;
    }
}
FAKEPHP
    );
    file_put_contents($fixture.'/private/vendor/PHPMailerAutoload.php', <<<'FAKEPHP'
<?php
final class PHPMailer {
    public static array $attempts=[];
    public static bool $result=true;
    public static ?int $failureAt=null;
    public $CharSet,$Subject,$From,$Port,$SMTPSecure,$SMTPDebug,$Debugoutput,$AuthType,$Host,$SMTPAuth,$Username,$Password,$Helo,$Sender,$SMTPOptions;
    private array $to=[], $reply=[];
    private string $body='';
    public function isSMTP(): void {}
    public function setFrom($from,$name=''): bool { $this->From=$from;return true; }
    public function addAddress($to,$name=''): bool { $this->to[]=[$to,$name];return true; }
    public function addReplyTo($to,$name=''): bool { $this->reply[]=[$to,$name];return true; }
    public function getToAddresses(): array { return $this->to; }
    public function getReplyToAddresses(): array { return $this->reply; }
    public function getCcAddresses(): array { return []; }
    public function getBccAddresses(): array { return []; }
    public function getAttachments(): array { return []; }
    public function msgHTML($body): void { $this->body=$body; }
    public function send(): bool {
        self::$attempts[]=['to'=>$this->to,'reply'=>$this->reply,'subject'=>$this->Subject,'body'=>$this->body,'from'=>$this->From,
            'host'=>$this->Host,'auth'=>$this->SMTPAuth];
        return self::$result && self::$failureAt!==count(self::$attempts);
    }
}
FAKEPHP
    );

    require $fixture.'/app/ConnexioWeb.php';
    require $fixture.'/app/MailConfig.php';
    require $fixture.'/app/PendingCourseNotices.php';
    require $fixture.'/app/PendingCourseDelivery.php';
    // Environment only in this test process; no real addresses or SMTP credentials.
    putenv('SIF_ENV=development');
    putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
    putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa-fixture@prisma.cat');
    $_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
    $course=['ANY'=>2099,'MES'=>'02','CURS'=>'ABC','NOM_CURS'=>'Curs de prova','DATAI'=>'2099-02-20'];
    $student=['ID'=>100,'NOM'=>'Alumna','COGNOMS'=>'Prova','CORREU'=>'alumna@example.org','PAGAMENT'=>'10','ENTITAT'=>'','avisat'=>0,'DATA_INSC'=>'2099-01-03']+$course;
    $tutor=['DNI'=>'FIXTURE','NOM'=>'Tutor','COGNOMS'=>'Prova','CORREU'=>'tutor@example.org']+$course;
    ConnexioWeb::$people=[$student,$tutor];
    $secret='fixture-secret';
    $input = static function(string $type, $id) use ($secret): array {
        $groups=PendingCourseNotices::read(new ConnexioWeb()); $group=reset($groups);
        return ['channel'=>'qa','date'=>'2099-02-15','hour'=>'10:00','year'=>(string)$group['course']['ANY'],
            'month'=>(string)$group['course']['MES'],'code'=>$group['course']['CURS'],
            'token'=>PendingCourseDelivery::token($group['course'],$type,$group[$type][$id],$secret)];
    };
    $studentPost=$input('students',100);
    $tutorPost=$input('tutors','FIXTURE');
    checkCur013(PendingCourseDelivery::dispatch(['channel'=>'natural']+$studentPost,$secret)==='blocked','natural blocked in DEV');
    checkCur013(PendingCourseDelivery::dispatch(['token'=>str_repeat('f',64)]+$studentPost,$secret)==='stale','forged token');
    checkCur013(PendingCourseDelivery::dispatch(['month'=>'03']+$studentPost,$secret)==='stale','other edition');
    ConnexioWeb::$profile='';
    checkCur013(PendingCourseDelivery::dispatch($studentPost,$secret)==='profile','missing profile');
    ConnexioWeb::$profile='secretaria@prisma.cat||Secretaria';
    ConnexioWeb::$mutateDuringProfile=true;
    checkCur013(PendingCourseDelivery::dispatch($studentPost,$secret)==='stale','change after claim');
    checkCur013(PHPMailer::$attempts===[],'no stale SMTP');
    ConnexioWeb::$people[0]=$student;
    checkCur013(PendingCourseDelivery::dispatch($studentPost,$secret)==='sent','student QA');
    checkCur013(PendingCourseDelivery::dispatch($tutorPost,$secret)==='sent','tutor QA');
    checkCur013(count(PHPMailer::$attempts)===4,'two notices and two copies');
    foreach (PHPMailer::$attempts as $mail) {
        checkCur013($mail['to']===[['qa-fixture@prisma.cat','QA DEV']] && $mail['reply']===[['qa-fixture@prisma.cat','QA DEV']],'single QA envelope');
        checkCur013(str_starts_with($mail['subject'],'[DEV QA CUR013] ') && str_contains($mail['body'],'avis-legal') && str_contains($mail['body'],'15 de febrer del 2099</strong> a les 10:00'),'subject and deadline');
        checkCur013($mail['from']==='secretaria@prisma.cat' && !$mail['auth'],'Workspace sender');
    }
    checkCur013(str_contains(PHPMailer::$attempts[0]['subject'],'Alumne') && str_contains(PHPMailer::$attempts[0]['body'],'Recuperar el que has pagat.') && str_contains(PHPMailer::$attempts[0]['subject'],'Resguard') && PHPMailer::$attempts[0]['body']===PHPMailer::$attempts[1]['body'],'student template');
    checkCur013(str_contains(PHPMailer::$attempts[2]['subject'],'Tutor/a') && str_contains(PHPMailer::$attempts[2]['subject'],'Resguard') && str_contains(PHPMailer::$attempts[2]['body'],'més inscripcions') && PHPMailer::$attempts[2]['body']===PHPMailer::$attempts[3]['body'],'tutor template');
    ConnexioWeb::$people[0]['ANY']='2099';
    ConnexioWeb::$people[1]['ANY']='2099';
    ConnexioWeb::$people[0]['ID']='100';
    ConnexioWeb::$profile='';
    checkCur013(PendingCourseDelivery::dispatch($input('students',100),$secret)==='duplicate','duplicate after type change and missing profile');
    checkCur013(PendingCourseDelivery::previous(['ANY'=>'2099']+$course,'tutors',$tutor)==='Enviat a proves','tutor previous state');
    checkCur013(count(PHPMailer::$attempts)===4 && ConnexioWeb::$people[0]['avisat']===0,'QA never marks WEB');

    // Previous installations used serialize() with numeric columns before
    // canonical string keys. Simulate an existing confirmed delivery.
    ConnexioWeb::$people[0]['ID']='200';
    $legacy = $fixture.'/private/cur013/'.hash('sha256',serialize(['development',2099,'02','ABC','students',200])).'.state';
    file_put_contents($legacy,'sent');
    checkCur013(PendingCourseDelivery::dispatch($input('students',200),$secret)==='duplicate','old typed reservation');
    checkCur013(count(PHPMailer::$attempts)===4,'legacy reservation no SMTP');

    ConnexioWeb::$people[0]['ID']='300';
    ConnexioWeb::$profile='secretaria@formacio.prisma.cat|fixture-password|Secretaria';
    PHPMailer::$result=false;
    $third=$input('students',300);
    checkCur013(PendingCourseDelivery::dispatch($third,$secret)==='review','SMTP uncertain');
    PHPMailer::$result=true;
    checkCur013(PendingCourseDelivery::dispatch($third,$secret)==='review','uncertain not retried');
    checkCur013(count(PHPMailer::$attempts)===5 && PHPMailer::$attempts[4]['auth'],'Comvive path');
    ConnexioWeb::$people[0]['ID']='400';
    PHPMailer::$failureAt=7; // resguard accepted, notice uncertain
    $fourth=$input('students',400);
    checkCur013(PendingCourseDelivery::dispatch($fourth,$secret)==='review','partial pair needs review');
    PHPMailer::$failureAt=null;
    checkCur013(PendingCourseDelivery::dispatch($fourth,$secret)==='review' && count(PHPMailer::$attempts)===7,'partial pair not retried');

    // Historical response changes invalidate the approved token; raw notes never enter mail.
    ConnexioWeb::$people[0]['ID']='500';
    ConnexioWeb::$people[0]['PAGAMENT']='0';
    $inspect = static function(string $status, ?int $records, ?int $replies) use ($secret): void {
        $groups=PendingCourseNotices::read(new ConnexioWeb(),null,true);
        $group=reset($groups);
        checkCur013($group['history']===['status'=>$status,'records'=>$records,'replies'=>$replies],'history summary '.$status);
        $html=PendingCourseNotices::render($groups,'qa',$secret);
        checkCur013(str_contains($html,'data-history-status="'.$status.'"') && !str_contains($html,'PRIVATE FIXTURE'),'safe history render '.$status);
        $ordinary=PendingCourseNotices::read(new ConnexioWeb());
        checkCur013(!isset(reset($ordinary)['history']),'no diagnostic on ordinary reader');
    };
    $inspect('directory_missing',0,0);
    mkdir($fixture.'/private/fitxers');
    $history=$fixture.'/private/fitxers/observacions-cursos-pendents-2099-02-ABC.txt';
    $inspect('file_missing',0,0);
    file_put_contents($history,'');
    $inspect('valid',0,0);
    $unanswered=$input('students',500);
    file_put_contents($history,'500_###_PRIVATE FIXTURE_||_500_###__||_600_###__||_');
    $inspect('valid',2,1);
    checkCur013(PendingCourseDelivery::dispatch($unanswered,$secret)==='stale','changed historical response');
    checkCur013(PendingCourseDelivery::dispatch($input('students',500),$secret)==='sent','unpaid responded');
    checkCur013(str_contains(PHPMailer::$attempts[8]['body'],'DUES possibilitats') && !str_contains(PHPMailer::$attempts[8]['body'],'PRIVATE FIXTURE'),'historical response not disclosed');
    ConnexioWeb::$people[0]['ID']='600';
    checkCur013(PendingCourseDelivery::dispatch($input('students',600),$secret)==='sent','unpaid no response');
    checkCur013(str_contains(PHPMailer::$attempts[10]['body'],'Ens tornem a posar en contacte'),'confirmation variant');
    ConnexioWeb::$people[0]['ID']='700';
    file_put_contents($history,'malformed');
    checkCur013(PendingCourseDelivery::dispatch($input('students',700),$secret)==='stale' && count(PHPMailer::$attempts)===11,'invalid history blocks affected recipient');
    $inspect('invalid',null,null);
    unlink($history);
    if (function_exists('symlink') && @symlink($fixture.'/private/vendor/PHPMailerAutoload.php',$history)) {
        $inspect('unavailable',null,null);
        unlink($history);
    }
    checkCur013(PendingCourseNoticeHistory::inspect(['ANY'=>2099,'MES'=>'02','CURS'=>'../ABC'],$fixture.'/private')['status']==='invalid_edition','no path traversal');
    // Entity-paid is the other original path to two alternatives, independent of history.
    ConnexioWeb::$people[0]['ENTITAT']='Entitat de prova';
    checkCur013(PendingCourseDelivery::dispatch($input('students',700),$secret)==='sent','entity variant');
    checkCur013(count(PHPMailer::$attempts)===13 && PHPMailer::$attempts[11]['body']===PHPMailer::$attempts[12]['body']
        && str_contains(PHPMailer::$attempts[12]['body'],'DUES possibilitats')
        && !str_contains(PHPMailer::$attempts[12]['body'],'Recuperar el que has pagat.'),'entity notice and copy');
    foreach (array_slice(PHPMailer::$attempts,7) as $mail) {
        checkCur013($mail['to']===[['qa-fixture@prisma.cat','QA DEV']] && $mail['reply']===[['qa-fixture@prisma.cat','QA DEV']]
            && str_contains($mail['body'],'avis-legal'),'all remaining variants retain QA envelope and legal signature');
    }
    // Dedicated fixed diagnostic: same pair builder/transport, never a real enrolment.
    $before=ConnexioWeb::$people;
    $filesBefore=glob($fixture.'/private/cur013/*');
    $signature=['Secretaria de PrisMa','Secretaria'];
    checkCur013(PendingCourseDelivery::runQaVariant('other',$signature)==='blocked','allowlist');
    $_SERVER['HTTP_HOST']='intranet-pre.prisma.cat';
    checkCur013(PendingCourseDelivery::runQaVariant('entity',$signature)==='blocked','host boundary');
    $_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
    $startCount=count(PHPMailer::$attempts);
    foreach (['entity'=>'Pagament d’entitat','response'=>'Resposta prèvia'] as $case=>$label) {
        $at=count(PHPMailer::$attempts);
        checkCur013(PendingCourseDelivery::runQaVariant($case,$signature)==='sent','synthetic '.$case);
        checkCur013(count(PHPMailer::$attempts)===$at+2,'exact pair '.$case);
        $copy=PHPMailer::$attempts[$at]; $notice=PHPMailer::$attempts[$at+1];
        foreach ([$copy,$notice] as $message) {
            checkCur013($message['to']===[['qa-fixture@prisma.cat','QA DEV']] && $message['reply']===[['qa-fixture@prisma.cat','QA DEV']],'fixed envelope '.$case);
            checkCur013(str_contains($message['subject'],'[DEV QA CUR013] ') && str_contains($message['subject'],'PROVA FICTÍCIA CUR013') && str_contains($message['subject'],$label),'explicit synthetic subject '.$case);
            checkCur013(str_contains($message['body'],'DUES possibilitats') && !str_contains($message['body'],'Recuperar el que has pagat.') && str_contains($message['body'],'avis-legal'),'original template and signature '.$case);
            checkCur013(substr_count($message['body'],'<li style=')===2 && str_contains($message['body'],'alumne-prova@example.invalid'),'exact alternatives and fictitious identity '.$case);
        }
        checkCur013(str_contains($copy['subject'],'Resguard de Secretaria') && !str_contains($notice['subject'],'Resguard de Secretaria') && $copy['body']===$notice['body'],'resguard precedes notice '.$case);
        checkCur013(PendingCourseDelivery::runQaVariant($case,$signature)==='duplicate' && count(PHPMailer::$attempts)===$at+2,'no duplicate '.$case);
    }
    checkCur013(ConnexioWeb::$people===$before && count(PHPMailer::$attempts)===$startCount+4,'no enrolment edits, four attempts');
    $added=array_values(array_diff(glob($fixture.'/private/cur013/*'),$filesBefore));
    checkCur013(count($added)===4 && !array_filter($added,static fn($file)=>!str_starts_with(basename($file),'qa-variants-20261230-')),'only isolated reservations');
    // Simulate partial acceptance in the isolated fixture; never auto-replay.
    $path=$fixture.'/private/cur013/qa-variants-20261230-response.state';
    unlink($path);
    unlink($path.'.copy');
    PHPMailer::$failureAt=count(PHPMailer::$attempts)+2;
    checkCur013(PendingCourseDelivery::runQaVariant('response',$signature)==='review','synthetic partial failure');
    PHPMailer::$failureAt=null;
    $attempts=count(PHPMailer::$attempts);
    checkCur013(PendingCourseDelivery::runQaVariant('response',$signature)==='review' && count(PHPMailer::$attempts)===$attempts,'partial not retried');
    putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
    checkCur013(PendingCourseDelivery::runQaVariant('entity',$signature)==='blocked','synthetic gate unchanged');
    checkCur013(PendingCourseDelivery::dispatch($third,$secret)==='blocked','gate unchanged');
    echo "CUR013 dispatch integration PASS\n";
} finally {
    removeCur013Fixture($fixture);
}
