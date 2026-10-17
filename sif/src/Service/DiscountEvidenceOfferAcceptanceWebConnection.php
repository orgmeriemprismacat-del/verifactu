<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Dedicated least-privilege WEB account for UC116 user-confirmed offer acceptance. */
final class DiscountEvidenceOfferAcceptanceWebConnection
{
    public static function make(): \PDO
    {
        $environment=(string)getenv('SIF_ENV');
        if (!in_array($environment,['development','preproduction'],true)
            || getenv('SIF_UC116_ACCEPTANCE_ENABLED')!=='1') {
            throw new \RuntimeException('UC116_ACCEPTANCE_WRITER_DISABLED',503);
        }
        $dsn=trim((string)getenv('SIF_UC116_WEB_ACCEPT_DSN'));
        $user=trim((string)getenv('SIF_UC116_WEB_ACCEPT_USER'));
        $secret=(string)getenv('SIF_UC116_WEB_ACCEPT_PASSWORD');
        if ($dsn==='' || $user==='' || $secret===''
            || !str_starts_with($dsn,'mysql:')
            || !preg_match('/(?:^|;)charset=utf8mb4(?:;|$)/i',$dsn)) {
            throw new \RuntimeException('UC116_ACCEPTANCE_WRITER_NOT_CONFIGURED',503);
        }
        return new \PDO($dsn,$user,$secret,[
            \PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
    }
}