<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

final class NoviceSecretaryNotificationRecipient
{
    public static function fromConfig(array $config): string
    {
        $email=strtolower(trim((string)(($config['novice_promotion']??[])['secretary_notification_email']??'')));
        if ($email==='') $email='resguard.secretaria@formacio.prisma.cat';
        if (strlen($email)>190 || strpbrk($email,"\r\n\0")!==false || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
            throw SifException::conflict('Novice secretary notification recipient is invalid.');
        }
        return $email;
    }
}
