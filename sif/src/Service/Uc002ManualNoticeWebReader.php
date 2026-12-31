<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Private UC002-only WEB reader: never reuse an unrestricted legacy writer.
 * Uses a separately provisioned SELECT-only database account.
 * No production binding in this staged development adapter.
 */
final class Uc002ManualNoticeWebReader
{
    public static function connect(string $environment, PDO $sif, array $config): PDO
    {
        require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
        $expected = match (strtolower(trim($environment))) {
            'development' => ['sif_dev', 'web_dev'],
            'preproduction' => ['sif_pre', 'web_pre'],
            'production' => ManualLinkedRuntime::active(null,true)?[\SifDatabaseCredentialBoundary::configuredDatabase($config,'db'),\SifDatabaseCredentialBoundary::configuredDatabase($config,'legacy_db')]:throw SifException::unavailable('Workspace notice context required'),
            'test' => ['sif_test_uc002_notice', 'sif_test_uc002_notice_web'],
            default => throw SifException::unavailable('UC002 WEB notice reader prohibited in this environment'),
        };

        $dsn = getenv('SIF_UC002_WEB_NOTICE_READER_DSN');
        $user = getenv('SIF_UC002_WEB_NOTICE_READER_USER');
        $password = getenv('SIF_UC002_WEB_NOTICE_READER_PASSWORD');
        if (!is_string($dsn) || trim($dsn) === ''
            || !is_string($user) || trim($user) === ''
            || !is_string($password) || $password === '') {
            throw SifException::unavailable('UC002 WEB notice SELECT-only credentials are not configured');
        }
        // A DSN identifies a server/schema, NOT its MySQL privileges. A
        // dedicated SELECT account may legitimately connect to the same WEB
        // schema as an existing writer. Deny reuse of the writer *account*.
        self::assertDedicatedAccount($dsn, $user, $config);

        $sifSchema = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
        if ($sifSchema !== $expected[0]) {
            throw SifException::conflict('UC002 notice SIF schema is not verified');
        }

        $web = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $web->exec('SET NAMES utf8mb4');
        // Defense-in-depth in addition to the account's SELECT-only grants.
        // If MySQL cannot enforce a read-only session, fail closed.
        $web->exec('SET SESSION TRANSACTION READ ONLY');

        $webSchema = (string) $web->query('SELECT DATABASE()')->fetchColumn();
        if ($webSchema !== $expected[1]) {
            throw SifException::conflict('UC002 notice WEB schema is not verified');
        }
        if ($web->inTransaction()) {
            throw SifException::conflict('UC002 notice WEB reader must not inherit an open transaction');
        }
        return $web;
    }

    /**
     * Pure, offline-testable credential boundary. Identity of the account,
     * not equality of the DSN, separates this reader from fiscal/WEB writers.
     * Effective grants must still be verified in the target environment.
     */
    public static function assertDedicatedAccount(string $dsn, string $user, array $config): void
    {
        if (!str_starts_with(strtolower(trim($dsn)), 'mysql:')) {
            throw SifException::validation('UC002 notice WEB reader requires a MySQL DSN');
        }
        $reader = strtolower(trim($user));
        if ($reader === '') {
            throw SifException::validation('UC002 notice WEB reader account is missing');
        }
        foreach (['db', 'legacy_db', 'legacy_intranet_db'] as $section) {
            $writer = $config[$section]['user'] ?? null;
            if (is_string($writer) && trim($writer) !== ''
                && hash_equals($reader, strtolower(trim($writer)))
            ) {
                throw SifException::conflict('UC002 notice reader must use a dedicated MySQL account');
            }
        }
    }
}
