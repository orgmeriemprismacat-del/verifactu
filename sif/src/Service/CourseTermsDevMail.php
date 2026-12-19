<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Canonical DEV-only transport for the course-terms outbox. No direct student delivery. */
final class CourseTermsDevMail
{
    public static function open(PDO $web): \Closure
    {
        if (getenv('SIF_ENV') !== 'development' || getenv('SIF_COURSE_TERMS_DEV') !== '1'
            || getenv('SIF_COURSE_TERMS_MAIL_DEV') !== '1') throw new \LogicException('Course terms mail disabled');
        $destination = CoursePaymentLegacySmtpProfile::deliveryDestination('development', '');
        $config = (new CoursePaymentLegacySmtpProfile())->resolve($web, 'development');
        $config['env'] = 'development';
        $config['dev_test_recipient'] = $destination;
        $transport = new NotificationPhpMailerTransport($config);
        return static fn(array $message): string => self::dispatch($transport, $destination, $message);
    }

    /** Return the outbox key only after the transport reports acceptance. */
    public static function dispatch(NotificationMailTransportInterface $transport, string $destination, array $message): string
    {
        $key = $message['key'] ?? null;
        $to = $message['to'] ?? null;
        $subject = $message['subject'] ?? null;
        $body = $message['text'] ?? null;
        if (getenv('SIF_ENV') !== 'development' || getenv('SIF_COURSE_TERMS_DEV') !== '1'
            || getenv('SIF_COURSE_TERMS_MAIL_DEV') !== '1'
            || !hash_equals($destination, CoursePaymentLegacySmtpProfile::deliveryDestination('development', ''))
            || !is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)
            || !is_string($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)
            || hash_equals($destination, strtolower(trim($to)))
            || $subject !== 'Fraccionament del pagament' || !is_string($body) || trim($body) === ''
            || str_contains($body, '[ENLLAC_PAY]')) throw new \DomainException('Unsafe course terms DEV mail');
        $receipt = $transport->send([
            'to'=>$to, 'subject'=>$subject, 'text'=>$body,
            'html'=>nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            'attachments'=>[], 'archive_payment_copy'=>false,
        ], 'COURSE-TERMS|' . $key);
        if (trim($receipt) === '' || strlen($receipt) > 120 || strpbrk($receipt, "\r\n\0") !== false) {
            throw new \RuntimeException('Uncertain SMTP acceptance');
        }
        return $key;
    }
}
