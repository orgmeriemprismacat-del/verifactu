<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Service\ManualLinkedRuntime;
use Prisma\Sif\Service\TransitionalCronEnvironment;

/** Same read-only admission for PREFLIGHT and RUN, before the first queue claim. */
final class RedsysProductionWriters
{
    public static function requested(array $config): bool
    {
        return ($config['env'] ?? null) === 'production'
            && (getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1' || ManualLinkedRuntime::fenceRequested());
    }

    /** Only the destination may be inherited. Never inherit reader credentials. */
    public static function settings(array $config, string $prefix): array
    {
        if (!in_array($prefix, ['SIF_REDSYS_WEB_WRITER', 'SIF_UC047_WEB_WRITE'], true)) {
            throw new \InvalidArgumentException('Unknown payment writer');
        }
        $dsn = getenv($prefix.'_DSN');
        return [
            'dsn' => $dsn === false ? ($config['legacy_db']['dsn'] ?? '') : $dsn,
            'user' => (string)getenv($prefix.'_USER'),
            'password' => (string)getenv($prefix.'_PASSWORD'),
        ];
    }

    /** No credentials or raw driver messages in the private cron report. */
    public static function checks(array $config): array
    {
        $checks = [
            'projection_fence_requested' => getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED') === '1',
            'projection_fence_qualified' => getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED') === '1',
            'uc047_enabled' => getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1',
            'production_transitional' => false,
        ];
        try {
            TransitionalCronEnvironment::assertTransitional($config);
            $checks['production_transitional'] = TransitionalCronEnvironment::environment($config) === 'production'
                && TransitionalCronEnvironment::runtimeTransitional();
        } catch (\Throwable) {}
        $payment = self::settings($config, 'SIF_REDSYS_WEB_WRITER');
        $summary = self::settings($config, 'SIF_UC047_WEB_WRITE');
        foreach (['redsys_writer_config'=>$payment, 'uc047_writer_config'=>$summary] as $key=>$writer) {
            $checks[$key] = false;
            try {
                ConnectionFactory::assertDedicatedWebWriter($config, $writer);
                $checks[$key] = trim($writer['user']) !== '' && trim($writer['user']) === $writer['user'];
            } catch (\Throwable) {}
        }
        $checks['independent_web_writers'] = strcasecmp($payment['user'], $summary['user']) !== 0
            && $payment['password'] !== $summary['password'];
        return $checks;
    }

    /** Open both accounts with the existing schema, session and exact grant checks. */
    public static function open(array $config, \PDO $reader, \PDO $sif, array &$checks): array
    {
        $checks = self::checks($config);
        if (in_array(false, $checks, true) || !ManualLinkedRuntime::fenceEnabled()) {
            throw new \RuntimeException('REDSYS_PRODUCTION_WRITERS_NOT_CONFIGURED');
        }
        $checks['redsys_writer_session'] = false;
        $payment = ConnectionFactory::makeRedsysProjectionWriter($config);
        $checks['redsys_writer_session'] = true;
        $checks['uc047_writer_session'] = false;
        $summary = Uc047LegacyWebWriterConnection::open($config, $reader);
        $checks['uc047_writer_session'] = true;
        foreach (['sif'=>[$sif, ['revision','projection','projection_item','projection_event']],
                  'web'=>[$summary, ['state','history']]] as $role=>[$db,$names]) {
            foreach ($names as $name) {
                $key = 'uc047_'.$role.'_'.$name;
                $checks[$key] = false;
                $q = $db->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                    AND BINARY TABLE_NAME=BINARY ? AND TABLE_TYPE='BASE TABLE' LIMIT 1");
                $checks[$key] = $q && $q->execute(['sif_legacy_summary_'.$name]) && (int)$q->fetchColumn() === 1;
            }
        }
        if (in_array(false, $checks, true)) throw new \RuntimeException('UC047_SCHEMA_INCOMPLETE');
        return [$payment, $summary];
    }
}
