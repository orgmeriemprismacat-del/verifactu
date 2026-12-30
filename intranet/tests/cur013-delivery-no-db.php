<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PendingCourseDelivery.php';
require_once __DIR__.'/../app/MailConfig.php';

require_once __DIR__.'/../app/Cur010LegacySqlCatalogue.php';

function check013(bool $ok): void {
    if (!$ok) throw new LogicException('CUR013 delivery regression');
}
$mark = (new ReflectionClass(PendingCourseDelivery::class))->getConstant('MARK');
check013(Cur010LegacySqlCatalogue::policy($mark) === ['cur013MarkPendingNotice','ENROLLMENT_ID',6]);
check013(substr_count($mark,'?') === 6 && str_ends_with($mark,' AND ID=?'));
$course = ['ANY'=>2031,'MES'=>'02','CURS'=>'XYZ','NOM_CURS'=>'A < B','DATAI'=>'2031-02-20'];
$person = ['ID'=>12,'NOM'=>'A <b>', 'CORREU'=>'alumne@example.org','PAGAMENT'=>10,'ENTITAT'=>''];
$secret = 'synthetic-only';
$token = PendingCourseDelivery::token($course,'students',$person,$secret);
check013($token !== PendingCourseDelivery::token(['MES'=>'03']+$course,'students',$person,$secret));
check013($token !== PendingCourseDelivery::token($course,'students',['CORREU'=>'other@example.org']+$person,$secret));
check013($token !== PendingCourseDelivery::token($course,'tutors',$person,$secret));
$limit = PendingCourseDelivery::deadline('2099-01-02','08:00');
foreach ([['2099-02-29','09:00'],['2099-01-01','19:00'],['2001-01-01','12:00']] as $invalid) {
    try { PendingCourseDelivery::deadline(...$invalid); throw new LogicException('Invalid deadline accepted'); }
    catch (InvalidArgumentException $expected) { check013($expected->getCode()===422); }
}
[, $student] = PendingCourseDelivery::message($course,'students',$person,$limit);
[, $company] = PendingCourseDelivery::message($course,'students',['ENTITAT'=>'X']+$person,$limit);
[, $tutor] = PendingCourseDelivery::message($course,'tutors',$person,$limit);
check013(str_contains($student,'TRES possibilitats') && str_contains($student,'Recuperar el que has pagat.') && str_contains($company,'DUES possibilitats') && !str_contains($company,'Recuperar el que has pagat.'));
[, $responded] = PendingCourseDelivery::message($course,'students',['PAGAMENT'=>0,'legacy_response'=>true]+$person,$limit);
[, $unresponded] = PendingCourseDelivery::message($course,'students',['PAGAMENT'=>0,'legacy_response'=>false]+$person,$limit);
check013(str_contains($responded,'DUES possibilitats') && !str_contains($responded,'Recuperar el que has pagat.'));
check013(str_contains($unresponded,'Ens tornem a posar en contacte') && !str_contains($unresponded,'possibilitats'));
try { PendingCourseDelivery::message($course,'students',['PAGAMENT'=>0,'legacy_response'=>null]+$person,$limit); throw new LogicException('Ambiguous observation accepted'); }
catch (InvalidArgumentException $expected) { check013($expected->getMessage()==='CUR013_OBSERVATIONS_REVIEW'); }
check013(str_contains(IntranetPendingCourseMailComposer::signedHtml($student,['Agent <Prova>','Secretaria']),'Agent &lt;Prova&gt;'));
check013(str_contains(IntranetPendingCourseMailComposer::signedHtml($tutor,['Agent','Secretaria']),'avis-legal'));
check013(str_contains($tutor,'estem a l’espera de més inscripcions') && !str_contains($tutor,'possibilitats'));
check013(str_contains($student,'A &lt;b&gt;') && str_contains($tutor,'2 de gener del 2099</strong> a les 08:00'));
check013(IntranetPendingCourseMailComposer::generalVariant('students',$person)==='three');
check013(IntranetPendingCourseMailComposer::generalVariant('students',['ENTITAT'=>'X','PAGAMENT'=>0]+$person)==='two');
check013(IntranetPendingCourseMailComposer::generalVariant('students',['PAGAMENT'=>0,'legacy_response'=>true]+$person)==='two');
check013(IntranetPendingCourseMailComposer::generalVariant('students',['PAGAMENT'=>0,'legacy_response'=>false]+$person)==='interest');
check013(IntranetPendingCourseMailComposer::generalVariant('tutors',$person)==='tutor');
foreach ([-1,'invalid','1e1000'] as $bad) {
    try { IntranetPendingCourseMailComposer::generalVariant('students',['PAGAMENT'=>$bad]+$person); throw new LogicException('Invalid payment accepted'); }
    catch (InvalidArgumentException $expected) { check013($expected->getMessage()==='CUR013_MESSAGE_PAYMENT'); }
}
[, $linked] = PendingCourseDelivery::message($course,'students',['CORREU'=>'test?subject=unexpected@example.org']+$person,$limit);
check013(str_contains($linked,'mailto:test%3Fsubject%3Dunexpected@example.org') && !str_contains($linked,'href="mailto:test?'));
$individual = IntranetPendingCourseMailComposer::composeIndividual(
    ['ID'=>12,'ESTAT'=>'P','INSC CURS'=>'0','CORREU'=>'test?subject=unexpected@example.org']+$course+$person,
    new DateTimeImmutable('2031-02-01',new DateTimeZone('Europe/Madrid')));
check013(str_contains($individual['body_html'],'mailto:test%3Fsubject%3Dunexpected@example.org')
    && $individual['subject']==='Curs A < B pendent de començar (02/2031)' && $individual['email_sent']===false);
try { PendingCourseDelivery::message(['DATAI'=>'2031-02-20junk']+$course,'students',$person,$limit); throw new LogicException('Invalid start accepted'); }
catch (InvalidArgumentException $expected) { check013($expected->getMessage()==='CUR013_MESSAGE_DATA'); }
$file = sys_get_temp_dir().'/cur013-'.bin2hex(random_bytes(12));
try {
    $count = 0;
    $send = static function() use (&$count) { ++$count; return 'sent'; };
    check013(PendingCourseDelivery::once($file,fn()=>'blocked')==='blocked');
    check013(PendingCourseDelivery::once($file,$send)==='sent');
    check013(PendingCourseDelivery::once($file,$send)==='duplicate' && $count===1);
    unlink($file);
    check013(PendingCourseDelivery::once($file,fn()=>throw new RuntimeException())==='review');
    check013(PendingCourseDelivery::once($file,$send)==='review' && $count===1);
} finally { if (is_file($file)) unlink($file); }
echo "CUR013 delivery PASS\n";

// Isolated CLI process. No PHPMailer, network or real environment files.
final class Cur013FakeMailer {
    public $Subject='[DEV QA CUR013] Tutor/a · Curs', $From='secretaria@prisma.cat';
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
putenv('SIF_ENV=development');
$_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
check013(PendingCourseDelivery::channel()==='');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@prisma.cat');
check013(PendingCourseDelivery::channel()==='qa');
$fake = new Cur013FakeMailer();
check013(MailConfig::configureTpvIncidentQa($fake,$fake->From,'',$fake->From,'qa@prisma.cat'));
check013(MailConfig::sendCur013($fake,'qa@prisma.cat')==='sent');
$fake->address='alumne@example.org';
check013(MailConfig::sendCur013($fake,'qa@prisma.cat')==='blocked' && $fake->calls===1);
check013(MailConfig::sendCur013($fake,null)==='blocked');
$_SERVER['HTTP_HOST']='intranet-pre.prisma.cat';
check013(PendingCourseDelivery::channel()==='');
echo "CUR013 transport PASS\n";

// Storage preflight must not create files on GET; invalid storage must block
// delivery without preventing the read page from rendering.
$storage = (new ReflectionClass(PendingCourseDelivery::class))->getMethod('storageDirectory');
$fixture = sys_get_temp_dir().'/cur013-storage-'.bin2hex(random_bytes(8));
mkdir($fixture,0700);
try {
    $path = $storage->invoke(null,$fixture,false);
    check013($path===$fixture.'/cur013' && !file_exists($path));
    check013($storage->invoke(null,$fixture,true)===$path && is_dir($path));
    rmdir($path);
    file_put_contents($path,'not a directory');
    try { $storage->invoke(null,$fixture,false); throw new LogicException('Invalid storage accepted'); }
    catch (RuntimeException $expected) { check013($expected->getMessage()==='CUR013_STORAGE'); }
    unlink($path);
    if (function_exists('symlink') && @symlink($fixture,$path)) {
        try { $storage->invoke(null,$fixture,false); throw new LogicException('Symlink accepted'); }
        catch (RuntimeException $expected) { check013($expected->getMessage()==='CUR013_STORAGE'); }
        unlink($path);
    }
} finally {
    if (is_link($fixture.'/cur013') || is_file($fixture.'/cur013')) unlink($fixture.'/cur013');
    elseif (is_dir($fixture.'/cur013')) rmdir($fixture.'/cur013');
    rmdir($fixture);
}
echo "CUR013 storage PASS\n";
