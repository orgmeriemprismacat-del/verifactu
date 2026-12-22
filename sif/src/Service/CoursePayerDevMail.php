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

    public static function validInvitation(string $url): bool
    {
        return preg_match('!^https://pay-dev[.]prisma[.]cat/pagament/#[A-Za-z0-9._~%+/=-]+$!D',$url)===1
            && filter_var($url,FILTER_VALIDATE_URL)!==false;
    }

    /** Preview contains exactly one standalone placeholder; delivery exactly one approved link. */
    public static function validMessage(mixed $subject,mixed $text,bool $preview): bool
    {
        if (!is_string($subject) || !is_string($text) || trim($subject)==='' || strlen($subject)>500
            || preg_match('/[[:cntrl:]]/',$subject) || trim($text)==='' || strlen($text)>20000
            || str_contains($text,"\0")) return false;
        $matches=[];
        preg_match_all('!https?://[^\s]+!i',$text,$matches);
        if ($preview) return substr_count($text,'[ENLLAC_PAY]')===1
            && preg_match('/^\[ENLLAC_PAY\]\r?$/m',$text)===1 && $matches[0]===[];
        return !str_contains($text,'[ENLLAC_PAY]') && count($matches[0])===1
            && self::validInvitation($matches[0][0])
            && preg_match('/^'.preg_quote($matches[0][0],'/').'\r?$/m',$text)===1;
    }

    public static function dispatch(NotificationMailTransportInterface $transport,string $key,string $to,
        string $subject,string $text,string $expected):string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$key) || !filter_var($to,FILTER_VALIDATE_EMAIL)
            || $expected==='' || !hash_equals($expected,self::destinationHash()??'')
            || hash_equals($expected,hash('sha256',strtolower(trim($to))))
            || !self::validMessage($subject,$text,false)) throw new \DomainException('Invalid QA message');
        preg_match('!https://[^\s]+!',$text,$link);
        $safe=htmlspecialchars($link[0],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html=str_replace($safe,'<a href="'.$safe.'">'.$safe.'</a>',nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')));
        $ref=$transport->send(['to'=>$to,'subject'=>$subject,'text'=>$text,
            'html'=>$html,
            'attachments'=>[],'archive_payment_copy'=>false],'COURSE-PAYER-V2|'.$key);
        if (trim($ref)===''||strlen($ref)>120||strpbrk($ref,"\r\n\0")!==false) throw new \RuntimeException('Uncertain SMTP outcome');
        return hash('sha256',$ref);
    }
}

