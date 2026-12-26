<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-023 first-manual atomic gate. Refuse a cross-environment DB connection
 * before any transaction, attestation or fiscal writer is reachable.
 * This only reads PDO metadata, never creates schema or alters SIF_ENV.
 */
final class ManualFirstFractionRuntimeDatabaseGuard
{
    private const DATABASES = [
        'development' => 'sif_dev',
        'test' => 'sif_test',
        'preproduction' => 'sif_pre',
    ];

    public function assertSafeTarget(PDO $db, string $environment, bool $recovery=false): void
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('UC023 must validate its database target before fiscal transaction');
        }
        $this->assertDatabase($db, $environment,$recovery);
    }

    /** Reject a PDO USE <other_db> inside the same fiscal transaction. */
    public function assertStillSafeTarget(PDO $db, string $environment): void
    {
        if (!$db->inTransaction()) {
            throw SifException::unavailable('UC023 fiscal transaction lost before database target recheck');
        }
        $this->assertDatabase($db, $environment);
    }

    private function assertDatabase(PDO $db, string $environment,bool $recovery=false): void
    {
        $expected = $environment==='production'&&(ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)||($recovery&&ManualLinkedRuntime::active('RECOVERY',true)))?'factures':(self::DATABASES[$environment]??null);
        if ($expected === null) {
            throw SifException::unavailable('UC023 first-manual target environment is not authorized');
        }
        try {
            $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver !== 'mysql') {
                throw SifException::conflict('UC023 first-manual fiscal writer requires MySQL');
            }
            $statement = $db->query('SELECT DATABASE()');
            $actual = $statement instanceof \PDOStatement ? $statement->fetchColumn() : false;
        } catch (SifException $e) {
            throw $e;
        } catch (\Throwable) {
            throw SifException::unavailable('UC023 cannot verify its isolated SIF database target');
        }
        if (!is_string($actual) || $actual !== $expected) {
            throw SifException::conflict('UC023 first-manual database is not the isolated environment target');
        }
    }
}
