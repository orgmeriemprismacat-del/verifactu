<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\{CourseTermsDevMail,NotificationMailTransportInterface};

final class TermsFakeTransport implements NotificationMailTransportInterface {
    public array $messages=[];
    public string $receipt='smtp-accepted';
    public function send(array $message,string $key): string {
        $this->messages[]=[$message,$key];
        return $this->receipt;
    }
}
$check=static function(bool $ok):void { if (!$ok) throw new RuntimeException('Assertion failed'); };
$reject=static function(callable $fn):void {
    try { $fn(); } catch (DomainException|RuntimeException $error) { return; }
    throw new LogicException('Expected rejection');
};
putenv('SIF_ENV=development');
putenv('SIF_COURSE_TERMS_DEV=1');
putenv('SIF_COURSE_TERMS_MAIL_DEV=1');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
$transport=new TermsFakeTransport();
$key=str_repeat('b',64);
$message=['key'=>$key, 'to'=>'alumne@example.test','subject'=>'Fraccionament del pagament','text'=>"Acord\n100 €"];
$check(CourseTermsDevMail::dispatch($transport,'qa@example.test',$message)===$key);
$check(count($transport->messages)===1);
[$mail,$identity]=$transport->messages[0];
$check($identity==='COURSE-TERMS|'.$key && $mail['archive_payment_copy']===false
    && $mail['attachments']===[] && $mail['to']===$message['to'] && $mail['text']===$message['text']);
$reject(fn()=>CourseTermsDevMail::dispatch($transport,'qa@example.test',array_replace($message,['to'=>'qa@example.test'])));
$reject(fn()=>CourseTermsDevMail::dispatch($transport,'qa@example.test',array_replace($message,['text'=>'[ENLLAC_PAY]'])));
$reject(fn()=>CourseTermsDevMail::dispatch($transport,'qa@example.test',array_replace($message,['key'=>'invalid'])));
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=other@example.test');
$reject(fn()=>CourseTermsDevMail::dispatch($transport,'qa@example.test',$message));
$check(count($transport->messages)===1);
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
$transport->receipt='';
$reject(fn()=>CourseTermsDevMail::dispatch($transport,'qa@example.test',$message));
putenv('SIF_ENV=production');
$reject(fn()=>CourseTermsDevMail::dispatch($transport,'qa@example.test',$message));
$check(count($transport->messages)===2);
echo "COURSE_TERMS_DEV_MAIL PASS (fake transport only)\n";
