<?php
declare(strict_types=1);
use Prisma\Sif\Service\{CoursePayerDevMail as DevMail,NotificationMailTransportInterface};
foreach (['NotificationMailTransportInterface','CoursePaymentLegacySmtpProfile','CoursePayerDevMail'] as $name) {
    require_once dirname(__DIR__).'/src/Service/'.$name.'.php';
}
require_once dirname(__DIR__,2).'/intranet/app/PayerV2Template.php';

function checkDevMail(bool $condition):void {
    if (!$condition) throw new RuntimeException('Unexpected DEV dispatch');
}
$fake=new class implements NotificationMailTransportInterface {
    public array $messages=[];
    public string $ref='test-acceptance';
    public function send(array $message,string $messageKey):string {
        $this->messages[$messageKey]=$message;
        return $this->ref;
    }
};
putenv('SIF_ENV=development');
putenv('SIF_PAYER_V2_SMTP_DEV=1');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.org');
$key=str_repeat('b',32);
$hash=DevMail::destinationHash();
checkDevMail($hash===hash('sha256','qa@example.org'));
$mail=(new PayerV2Template())->message('Joana','Art & educació',1234,'https://pay-dev.prisma.cat/pagament/#test');
$dispatch=static fn(string $to)=>DevMail::dispatch($fake,$key,$to,$mail['subject'],$mail['text'],$hash);
checkDevMail($dispatch('centre@example.org')===hash('sha256',$fake->ref));
$m=$fake->messages['COURSE-PAYER-V2|'.$key];
checkDevMail($m['text']===$mail['text']&&str_contains($m['html'],'Art &amp; educació')
    && $m['attachments']===[] && !$m['archive_payment_copy']);
foreach (['qa@example.org','invalid'] as $recipient) {
    try { $dispatch($recipient); throw new LogicException('Unexpected send'); } catch (DomainException $ok) {}
}
$preview=(new PayerV2Template())->message('Joana','Art & educació',1234,'[ENLLAC_PAY]');
checkDevMail(DevMail::validMessage($preview['subject'],$preview['text'],true));
checkDevMail(!DevMail::validMessage($preview['subject'],$preview['text'],false));
foreach (['https://evil.example/pagament/#bad','https://pay-dev.prisma.cat@evil.example/pagament/#bad',
    'https://pay-dev.prisma.cat/pagament?token=bad','https://pay-dev.prisma.cat/pagament/#test\nhttps://evil.example/'] as $bad) {
    checkDevMail(!DevMail::validInvitation($bad));
}
checkDevMail(!DevMail::validMessage("Bad\r\nSubject",$mail['text'],false));
checkDevMail(!DevMail::validMessage($mail['subject'],$mail['text']."\nhttps://pay-dev.prisma.cat/pagament/#again",false));
checkDevMail(!DevMail::validMessage($preview['subject'],'Inline [ENLLAC_PAY]',true));
$fake->ref='';
try { $dispatch('centre@example.org'); throw new LogicException('Missing ACK'); } catch (RuntimeException $ok) {}
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=other@example.org');
try { $dispatch('centre@example.org'); throw new LogicException('Changed QA destination'); } catch (DomainException $ok) {}
putenv('SIF_ENV=production');
checkDevMail(DevMail::destinationHash()===null);
echo "DEV transport boundary OK\n";
