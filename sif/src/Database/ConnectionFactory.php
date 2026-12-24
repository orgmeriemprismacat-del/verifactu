<?php

namespace Prisma\Sif\Database;

final class ConnectionFactory
{
    public static function make(array $config): \PDO
    {
        return self::makeFromConfig($config['db'] ?? [], 'SIF DB');
    }

    public static function makeLegacy(array $config): \PDO
    {
        $db=self::makeFromConfig($config['legacy_db'] ?? [], 'Legacy DB');
        if(self::crossChannelFenceRequested())TransitionalWebGrantBoundary::assertSession($db,'web',$config['legacy_db_profile']??'reader');
        return $db;
    }

    public static function makeLegacyIntranet(array $config): \PDO
    {
        $db=self::makeFromConfig($config['legacy_intranet_db'] ?? [], 'Legacy intranet DB');
        if(self::crossChannelFenceRequested())TransitionalWebGrantBoundary::assertSession($db,'intranet');
        return $db;
    }

    /**
     * Exceptional UC-019 writer account, distinct from the shared readonly
     * SIF_LEGACY_DB credentials. DEV only; privileges limited to WEB.VALID_DESC.
     */
    public static function makeUsocSecretaryWriter(array $config): \PDO
    {
        if (!(($config['env'] ?? null)==='development' && getenv('SIF_ENV')==='development'
            && getenv('SIF_UC019_SECRETARIA_DEV_ENABLED')==='1')
            && !\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('USOC',$config)) {
            throw new \RuntimeException('UC-019 secretary writer unavailable');
        }
        $writer=$config['uc019_secretary_web_write_db'] ?? [];
        if (($config['env'] ?? null)!=='development') {
            $dsn=$writer['dsn']??'';
            if (!is_string($dsn) || !str_starts_with($dsn,'mysql:')
                || preg_match_all('/(?:^|;)\s*dbname\s*=\s*([^;]+)(?=;|$)/i',substr($dsn,6),$matches)!==1
                || trim($matches[1][0])!==\Prisma\Sif\Service\TransitionalBusinessRuntime::schema('web')
                || empty($writer['user']) || empty($writer['password']))
                throw new \RuntimeException('UC-019 dedicated writer required');
            foreach (['db','legacy_db','legacy_intranet_db'] as $role) {
                $reader=$config[$role]??[];
                if (($writer['user']??null)===($reader['user']??null)
                    || ($writer['password']??null)===($reader['password']??null))
                    throw new \RuntimeException('UC-019 dedicated writer required');
            }
        }
        $pdo=self::makeFromConfig($writer, 'UC-019 WEB writer');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($pdo,'web');
        if(self::crossChannelFenceRequested())TransitionalWebGrantBoundary::assertSession($pdo,'web','usoc_secretary');
        return $pdo;
    }

    private static function crossChannelFenceRequested():bool
    {
        $suffix=match(getenv('SIF_ENV')){'preproduction'=>'PRE','production'=>'PROD',default=>null};
        return $suffix!==null&&(getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1');
    }

    /** Separate reconciliation writer; never grant UPDATE to the reader. */
    public static function makeClaimProjectionWriter(array $config): \PDO
    {
        if(!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled())
            throw new \LogicException('Claim projection writer requires qualified fence');
        $writer=['dsn'=>(string)getenv('SIF_CLAIM_WEB_WRITER_DSN'),
            'user'=>(string)getenv('SIF_CLAIM_WEB_WRITER_USER'),
            'password'=>(string)getenv('SIF_CLAIM_WEB_WRITER_PASSWORD')];
        self::assertDedicatedWebWriter($config,$writer);
        $config['legacy_db']=$writer;
        $config['legacy_db_profile']='claim_projection';
        return self::makeLegacy($config);
    }

    public static function makeRedsysProjectionWriter(array $config): \PDO
    {
        if(!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled())
            throw new \LogicException('Redsys projection writer requires qualified fence');
        $writer=['dsn'=>(string)getenv('SIF_REDSYS_WEB_WRITER_DSN'),
            'user'=>(string)getenv('SIF_REDSYS_WEB_WRITER_USER'),
            'password'=>(string)getenv('SIF_REDSYS_WEB_WRITER_PASSWORD')];
        self::assertDedicatedWebWriter($config,$writer);
        $config['legacy_db']=$writer;
        $config['legacy_db_profile']='redsys_projection';
        return self::makeLegacy($config);
    }

    public static function assertDedicatedWebWriter(array $config,array $writer):void
    {
        if(empty($writer['dsn'])||empty($writer['user'])||empty($writer['password'])
            ||($writer['dsn']??null)!==($config['legacy_db']['dsn']??null))
            throw new \RuntimeException('Dedicated WEB writer configuration required');
        foreach(['db','legacy_db','legacy_intranet_db'] as $role){
            $other=$config[$role]??[];
            if($writer['user']===($other['user']??null)||$writer['password']===($other['password']??null))
                throw new \RuntimeException('Dedicated WEB writer credential reused');
        }
    }

    private static function makeFromConfig(array $dbConfig, string $label): \PDO
    {
        $dsn = (string) ($dbConfig['dsn'] ?? '');
        if ($dsn === '') {
            throw new \RuntimeException("{$label} DSN not configured");
        }

        $db = new \PDO(
            $dsn,
            (string) ($dbConfig['user'] ?? ''),
            (string) ($dbConfig['password'] ?? ''),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $db->exec('SET NAMES utf8mb4');

        return $db;
    }
}
