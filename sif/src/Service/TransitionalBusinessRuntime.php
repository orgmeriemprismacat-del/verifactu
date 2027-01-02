<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Non-DEV business releases are independent, explicit and fail closed. */
final class TransitionalBusinessRuntime
{
    private const SCOPES = ['USOC','NOVICE','DISCOUNT','DISCOUNT_PROJECTION','DISCOUNT_INTAKE','DISCOUNT_PAYMENT','MANUAL_UC004'];
    private const TARGETS = [
        'development' => ['sif_dev','web_dev','intra_dev','pay-dev.prisma.cat'],
        'preproduction' => ['sif_pre','web_pre','intra_pre','pay-pre.prisma.cat'],
        'production' => ['factures',null,'intranet_prisma','pay.prisma.cat'],
    ];

    public static function enabled(string $scope, ?array $config = null): bool
    {
        $env = getenv('SIF_ENV');
        $suffix = match ($env) {'preproduction'=>'PRE','production'=>'PROD',default=>null};
        if ($suffix === null || !in_array($scope,self::SCOPES,true)
            || !TransitionalCronEnvironment::runtimeTransitional()
            || getenv('SIF_TRANSITIONAL_'.$scope.'_'.$suffix.'_ENABLED') !== '1') return false;
        return $config === null || (($config['env'] ?? null) === $env
            && ($config['aeat']['send_enabled'] ?? null) === false
            && ($config['documents']['fiscal_qr_enabled'] ?? null) === false);
    }

    public static function individualCancellation(): bool
    {
        return getenv('SIF_ENV')==='development'
            || (getenv('SIF_ENV')==='preproduction' && ManualLinkedRuntime::fenceEnabled());
    }

    public static function paidIndividualPre(): bool
    {
        return getenv('SIF_ENV')==='preproduction' && self::individualCancellation()
            && getenv('SIF_CANCELLATION_2008_PAID')==='1';
    }

    /** Only the locked individual operator path may use PRE evidence. */
    public static function assertIndividualEvidence(\PDO $sif,\PDO $web): void
    {
        if (getenv('SIF_ENV')==='development') {
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            return;
        }
        if (!self::paidIndividualPre() || $sif===$web || !$sif->inTransaction() || !$web->inTransaction())
            throw SifException::unavailable('Locked individual cancellation sessions required');
        Cur010ProjectionScope::pair($sif,$web,true);
    }

    public static function schema(string $kind): string
    {
        $env = getenv('SIF_ENV');
        $idx = array_search($kind,['sif','web','intranet','pay'],true);
        if (!isset(self::TARGETS[$env]) || $idx === false) throw SifException::unavailable('Business target unknown');
        if ($env === 'production' && $kind === 'web') {
            require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
            return \SifDatabaseCredentialBoundary::runtimeDatabase('legacy_db');
        }
        return self::TARGETS[$env][$idx];
    }

    public static function assertDatabase(\PDO $db, string $kind): void
    {
        $s=$db->query('SELECT DATABASE()');
        if (!$s instanceof \PDOStatement || $s->fetchColumn() !== self::schema($kind))
            throw SifException::unavailable('Business database identity mismatch');
    }

    public static function auditEnvironment(): string
    {
        return match(getenv('SIF_ENV')) {
            'development'=>'DEVELOPMENT','preproduction'=>'PREPRODUCTION','production'=>'PRODUCTION',
            default=>throw SifException::unavailable('Business audit environment unknown'),
        };
    }

    public static function payRequest(array $server): bool
    {
        $host=self::schema('pay');
        return in_array($server['HTTP_HOST'] ?? '',[$host,$host.':443'],true)
            && (in_array(strtolower((string)($server['HTTPS'] ?? '')),['on','1'],true)
                || (string)($server['SERVER_PORT'] ?? '')==='443');
    }
}
