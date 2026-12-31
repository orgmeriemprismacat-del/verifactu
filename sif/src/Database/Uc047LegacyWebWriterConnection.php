<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Exception\SifException;

/**
 * UC-047 WEB summary writer; NEVER promote the SIF_LEGACY_DB read account.
 * A separate, least-privilege WEB account is provisioned outside Git.
 */
final class Uc047LegacyWebWriterConnection
{
    /** @return array{dsn:string,user:string,password:string,database:string} */
    public static function preflight(array $config, array $credentials): array
    {
        $allowed = [
            'development' => 'web_dev',
            'test' => 'sif_legacy_test',
            'preproduction' => 'web_pre',
        ];
        $environment = (string) ($config['env'] ?? '');
        \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
        if(\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()){
            if ($environment === 'production') {
                require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
                $allowed['production']=\SifDatabaseCredentialBoundary::configuredDatabase($config,'legacy_db');
            }
            ConnectionFactory::assertDedicatedWebWriter($config,$credentials);
        }
        if (!isset($allowed[$environment])) {
            throw SifException::forbidden('UC047_WEB_WRITER_ENVIRONMENT_DISABLED');
        }
        if (($credentials['enabled'] ?? null) !== '1') {
            throw SifException::forbidden('UC047_WEB_WRITER_DISABLED');
        }
        $dsn = (string) ($credentials['dsn'] ?? '');
        $user = (string) ($credentials['user'] ?? '');
        $password = (string) ($credentials['password'] ?? '');
        $readerDsn = (string) ($config['legacy_db']['dsn'] ?? '');
        $readerUser = (string) ($config['legacy_db']['user'] ?? '');
        if ($dsn === '' || $readerDsn === '' || $dsn !== $readerDsn
            || $user === '' || $password === '' || $readerUser === ''
            || $user === $readerUser
            || $password === (string) ($config['db']['password'] ?? '')
            || $password === (string) ($config['legacy_intranet_db']['password'] ?? '')) {
            throw SifException::forbidden('UC047_WEB_WRITER_CREDENTIAL_BOUNDARY');
        }
        return ['dsn' => $dsn, 'user' => $user, 'password' => $password,
            'database' => $allowed[$environment]];
    }

    public static function open(array $config, \PDO $reader): \PDO
    {
        if ($reader->inTransaction()) {
            throw SifException::conflict('UC047_WEB_WRITER_REQUIRES_POSTCOMMIT_READER');
        }
        $settings = self::preflight($config, ($config['env'] ?? null) === 'production'
            ? ['enabled'=>getenv('SIF_UC047_WEB_WRITE_ENABLED')] + RedsysProductionWriters::settings($config, 'SIF_UC047_WEB_WRITE')
            : [
            'enabled' => getenv('SIF_UC047_WEB_WRITE_ENABLED') ?: '',
            'dsn' => getenv('SIF_UC047_WEB_WRITE_DSN') ?: '',
            'user' => getenv('SIF_UC047_WEB_WRITE_USER') ?: '',
            'password' => getenv('SIF_UC047_WEB_WRITE_PASSWORD') ?: '',
        ]);
        try {
            $writer = new \PDO($settings['dsn'], $settings['user'], $settings['password'],
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $writer->exec('SET NAMES utf8mb4');
            $source = $reader->query('SELECT DATABASE()')->fetchColumn();
            $destination = $writer->query('SELECT DATABASE()')->fetchColumn();
            if ($source !== $settings['database'] || $destination !== $settings['database']
                || $writer === $reader) {
                throw SifException::conflict('UC047_WEB_WRITER_DATABASE_MISMATCH');
            }
            if(\Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested())
                TransitionalWebGrantBoundary::assertSession($writer,'web','invoice_summary');
            return $writer;
        } catch (\Throwable $error) {
            if ($error instanceof SifException) throw $error;
            // Never include PDO diagnostics, DSNs, usernames or passwords.
            throw SifException::unavailable('UC047_WEB_WRITER_UNAVAILABLE');
        }
    }
}
