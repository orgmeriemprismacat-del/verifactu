<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Fail-closed target check for the private UC-023 read-only evidence CLI.
 * This runs BEFORE opening PDO and is not a substitute for DB grants,
 * hosting verification or the explicit production-read opt-in.
 */
final class Uc023EvidenceDatabaseTargetGate
{
    public function assertMatchesEnvironment(array $config): string
    {
        $env = strtolower(trim((string) ($config['env'] ?? '')));
        $dsn = trim((string) ($config['db']['dsn'] ?? ''));
        $schema = self::schemaFromDsn($dsn);

        $testDatabase = $schema === 'sif_test'
            || preg_match('/^sif_test_[a-z0-9_]+$/D', $schema) === 1;

        $allowed = match ($env) {
            'production', 'prod' => $schema === 'factures',
            'development', 'dev' => $schema === 'sif_dev',
            'preproduction', 'pre' => $schema === 'sif_pre',
            'test', 'testing', 'local' => $testDatabase,
            // Historical/migration diagnostics must use an isolated known
            // nonproduction SIF schema, never the live fiscal database.
            'migration' => $testDatabase || $schema === 'sif_dev' || $schema === 'sif_pre',
            default => false,
        };

        if (!$allowed) {
            throw new \RuntimeException('UC023 evidence database target does not match SIF_ENV');
        }
        return $schema;
    }

    /**
     * A DSN declaration is not evidence of the selected server-side schema.
     * Validate the *actual connection* with a SELECT in the read-only
     * transaction before inspecting any payment, invoice or audit records.
     */
    public function assertConnectedSchema(\PDO $db, string $expectedSchema): void
    {
        if ($expectedSchema === ''
            || preg_match('/^[a-z0-9_]+$/D', $expectedSchema) !== 1) {
            throw new \RuntimeException('UC023 expected database schema is invalid');
        }

        $query = $db->query('SELECT DATABASE()');
        $actual = $query === false ? false : $query->fetchColumn();
        if (!is_string($actual) || $actual !== $expectedSchema) {
            throw new \RuntimeException('UC023 connected database differs from the configured schema');
        }
    }

    private static function schemaFromDsn(string $dsn): string
    {
        if (!str_starts_with($dsn, 'mysql:')) {
            throw new \RuntimeException('UC023 evidence requires a MySQL database target');
        }
        $schemas = [];
        foreach (explode(';', substr($dsn, 6)) as $field) {
            if (trim($field) === '') {
                continue;
            }
            $parts = explode('=', $field, 2);
            if (count($parts) !== 2 || strtolower(trim($parts[0])) !== 'dbname') {
                continue;
            }
            $schema = trim($parts[1]);
            if (preg_match('/^[a-z0-9_]+$/D', $schema) !== 1) {
                throw new \RuntimeException('UC023 evidence has invalid database target');
            }
            $schemas[] = $schema;
        }
        if (count($schemas) !== 1) {
            throw new \RuntimeException('UC023 evidence requires one unambiguous database target');
        }
        return $schemas[0];
    }
}
