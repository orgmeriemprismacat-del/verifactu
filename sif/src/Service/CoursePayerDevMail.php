<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Private DEV worker only. The canonical SIF transport redirects to the configured QA inbox. */
final class CoursePayerDevMail
{
    public static function destinationHash(): ?string
    {
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_PAYER_V2_SMTP_DEV')!=='1') return null;
        try {
            return hash('sha256',CoursePaymentLegacySmtpProfile::deliveryDestination('development',''));
        } catch (\RuntimeException) {
            return null;
        }
    }

    /** Legacy profile resolution requires WEB outside a transaction. */
    public static function open(PDO $web,string $expected): NotificationMailTransportInterface
    {
        if (!hash_equals($expected,self::destinationHash()??'')||$expected==='') throw new \DomainException('QA unavailable');
        $config=(new CoursePaymentLegacySmtpProfile())->resolve($web,'development');
        $config['env']='development';
        $config['dev_test_recipient']=CoursePaymentLegacySmtpProfile::deliveryDestination('development','');
        if (!hash_equals($expected,hash('sha256',$config['dev_test_recipient']))) throw new \DomainException('QA changed');
        return new NotificationPhpMailerTransport($config);
    }

    public static function dispatch(NotificationMailTransportInterface $transport,string $key,string $to,
        string $subject,string $text,string $expected):string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$key) || !filter_var($to,FILTER_VALIDATE_EMAIL)
            || $expected==='' || !hash_equals($expected,self::destinationHash()??'')
            || hash_equals($expected,hash('sha256',strtolower(trim($to))))
            || trim($subject)==='' || strpbrk($subject,"\r\n\0")!==false || trim($text)===''
            || str_contains($text,'[ENLLAC_PAY]')) throw new \DomainException('Invalid QA message');
        $ref=$transport->send(['to'=>$to,'subject'=>$subject,'text'=>$text,
            'html'=>nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),
            'attachments'=>[],'archive_payment_copy'=>false],'COURSE-PAYER-V2|'.$key);
        if (trim($ref)===''||strlen($ref)>120||strpbrk($ref,"\r\n\0")!==false) throw new \RuntimeException('Uncertain SMTP outcome');
        return hash('sha256',$ref);
    }
}
