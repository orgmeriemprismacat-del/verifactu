<?php

declare(strict_types=1);

// Test-only SQLite connection adapter. No production entry point loads this.
namespace Prisma\Sif\Database;

final class ConnectionFactory
{
    public static function make(array $config): \PDO { return self::open(false); }
    public static function makeLegacy(array $config): \PDO { return self::open(true); }
    private static function open(bool $readOnly): \PDO
    {
        return new class((string) getenv('UC025_TEST_SQLITE_FILE'), $readOnly) extends \PDO {
            public function __construct(string $file, private bool $readOnly)
            {
                parent::__construct('sqlite:' . $file);
                $this->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                $this->sqliteCreateFunction('NOW', static fn (...$ignored) => '2026-10-16 12:00:00', -1);
                if ($readOnly) parent::exec('PRAGMA query_only=ON');
            }
            public function prepare(string $query, array $options = []): \PDOStatement|false
            { return parent::prepare(preg_replace('/BINARY e\\.DS_ORDER = BINARY ([pnri])\\.DS_ORDER/',
                    'e.DS_ORDER COLLATE BINARY = $1.DS_ORDER COLLATE BINARY',
                    str_replace('AND BINARY DS_ORDER = BINARY ?', 'AND DS_ORDER COLLATE BINARY = ?',
                        str_replace(' FOR UPDATE', '', $query))), $options); }
            public function exec(string $statement): int|false
            {
                if ($this->readOnly && $statement === 'SET TRANSACTION READ ONLY') return 0;
                return parent::exec($statement);
            }
        };
    }
}
