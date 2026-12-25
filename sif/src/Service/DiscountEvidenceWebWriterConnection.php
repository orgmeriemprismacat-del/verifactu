<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Dedicated least-privilege WEB projection writer; never reuse the legacy read account. */
final class DiscountEvidenceWebWriterConnection
{
    public static function make(): \PDO
    {
        $env = trim((string) getenv('SIF_ENV'));
        if ((!in_array($env, ['development', 'test', 'preproduction'], true)
                && !($env==='production' && TransitionalBusinessRuntime::enabled('DISCOUNT')
                    && TransitionalBusinessRuntime::enabled('DISCOUNT_PROJECTION')))
            || getenv('SIF_UC116_PROJECTION_ENABLED') !== '1') {
            throw new \RuntimeException('UC116_WEB_WRITER_DISABLED');
        }
        $dsn = trim((string) getenv('SIF_UC116_WEB_WRITE_DSN'));
        $user = trim((string) getenv('SIF_UC116_WEB_WRITE_USER'));
        $password = (string) getenv('SIF_UC116_WEB_WRITE_PASSWORD');
        if ($dsn === '' || $user === '' || $password === ''
            || !str_starts_with($dsn, 'mysql:')
            || !str_contains($dsn, 'charset=utf8mb4')) {
            throw new \RuntimeException('UC116_WEB_WRITER_NOT_CONFIGURED');
        }
        // DB credentials must be restricted at MySQL level to the requested WEB schema
        // and the two explicit tables/operations documented in the UC dossier.
        $pdo = new \PDO($dsn, $user, $password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if (in_array($env,['preproduction','production'],true)) {
            if ($user===getenv('SIF_LEGACY_DB_USER') || $password===getenv('SIF_LEGACY_DB_PASSWORD'))
                throw new \RuntimeException('UC116_WEB_WRITER_NOT_DEDICATED');
            TransitionalBusinessRuntime::assertDatabase($pdo,'web');
        }
        $pdo->exec('SET NAMES utf8mb4');
        require_once dirname(__DIR__,2).'/config/TransitionalDedicatedWebWriter.php';
            \TransitionalDedicatedWebWriter::assertIndependent($user,$password,'DISCOUNT_DOCUMENTARY');
            \TransitionalDedicatedWebWriter::assertPdo($pdo,'DISCOUNT_DOCUMENTARY');
            return $pdo;
    }
}
