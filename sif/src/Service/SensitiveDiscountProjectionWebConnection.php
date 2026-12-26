<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Only the approved UC020b projection flow may obtain a WEB-DEV writer. */
final class SensitiveDiscountProjectionWebConnection
{
    /** @param array{dsn:string,user:string,password:string} $config */
    public static function open(array $config): \PDO
    {
        if (!(getenv('SIF_ENV')==='development' && getenv('SIF_UC020B_PROJECTION_DEV_ENABLED')==='1')
            && !(TransitionalBusinessRuntime::enabled('DISCOUNT') && TransitionalBusinessRuntime::enabled('DISCOUNT_PROJECTION'))) {
            throw SifException::unavailable('UC020b WEB projection not enabled.');
        }
        if (!is_string($config['dsn'] ?? null)
            || !str_starts_with($config['dsn'], 'mysql:')
            || !is_string($config['user'] ?? null) || $config['user'] === ''
            || !is_string($config['password'] ?? null)) {
            throw SifException::unavailable('UC020b WEB projection writer not configured.');
        }
        $db = new \PDO(
            $config['dsn'], $config['user'], $config['password'],
            [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_EMULATE_PREPARES => false,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]
        );
        // Do not trust environment variable WEB_DB_NAME or DSN text alone.
        $statement = $db->prepare(
            'SELECT DATABASE() AS schema_name, @@autocommit AS autocommit_enabled'
        );
        if ($statement === false || $statement->execute() !== true) {
            throw SifException::unavailable('UC020b WEB schema proof unavailable.');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1
            || ($rows[0]['schema_name'] ?? null) !== TransitionalBusinessRuntime::schema('web')
            || (string)($rows[0]['autocommit_enabled'] ?? '') !== '1'
            || $db->inTransaction()) {
            throw SifException::unavailable('UC020b writer is not bound to transactional WEB DEV.');
        }
        require_once dirname(__DIR__,2).'/config/TransitionalDedicatedWebWriter.php';
            \TransitionalDedicatedWebWriter::assertIndependent($config['user'],$config['password'],'DISCOUNT_SENSITIVE');
            \TransitionalDedicatedWebWriter::assertPdo($db,'DISCOUNT_SENSITIVE');
            return $db;
    }
}
