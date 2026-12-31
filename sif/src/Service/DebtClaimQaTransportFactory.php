<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Shared composition point for UC012 FIRST/COURSE_END (#2219) and FINAL.
 * It only constructs the existing transport; no second mail service. */
final class DebtClaimQaTransportFactory
{
    public static function make(bool $send, array $config): ?NotificationMailTransportInterface
    {
        if(getenv('SIF_ENV')!=='development') throw SifException::conflict('UC012 DEV delivery unavailable');
        if(!$send) return null;
        if(getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1') throw SifException::conflict('UC012 QA SMTP disabled');
        return \Prisma\Sif\Service\WorkerSmtpProfile::transport($config, 'DEBT_CLAIM');
    }
}
