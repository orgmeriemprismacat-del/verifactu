<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Shared composition point for UC012 FIRST/COURSE_END (#2219) and FINAL.
 * It only constructs the existing transport; no second mail service. */
final class DebtClaimQaTransportFactory
{
    public static function make(bool $send): ?NotificationMailTransportInterface
    {
        if(getenv('SIF_ENV')!=='development') throw SifException::conflict('UC012 DEV delivery unavailable');
        if(!$send) return null;
        if(getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1') throw SifException::conflict('UC012 QA SMTP disabled');
        return new NotificationPhpMailerTransport([
            'env'=>'development','host'=>getenv('SIF_SMTP_HOST'),'port'=>getenv('SIF_SMTP_PORT')?:587,
            'username'=>getenv('SIF_SMTP_USERNAME'),'password'=>getenv('SIF_SMTP_PASSWORD'),
            'security'=>getenv('SIF_SMTP_ENCRYPTION')?:'tls','from_email'=>getenv('SIF_SMTP_FROM_EMAIL'),
            'from_name'=>getenv('SIF_SMTP_FROM_NAME')?:'PrisMa',
            'dev_test_recipient'=>getenv('SIF_DEV_SMTP_TEST_RECIPIENT')
        ]);
    }
}
