<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;

/**
 * Disposable logical WEB reader for qualified signed bank checkout.
 *
 * MySQL READ ONLY transactions cannot hold the FOR SHARE locks required by
 * UC116/UC091/UC130. Keep the session default READ ONLY; explicitly own a
 * locking-read transaction only where the existing owner calls beginTransaction.
 * The application SQL boundary remains read-only in either mode.
 * This is NOT a certification of the hosting account's physical grants.
 */
final class PayCheckoutWebReader extends PDO
{
    private bool $nextReadOnly = false;

    public function __construct(string $dsn, string $user, string $password, string $schema = 'web_dev')
    {
        if (!in_array($schema, ['web_dev','web','gestio'], true)
            || ($schema === 'web_dev' ? getenv('SIF_ENV') !== 'development' : getenv('SIF_ENV') !== 'production')) {
            throw SifException::unavailable('PAY_CHECKOUT_WEB_READER_CONTEXT');
        }
        try {
            parent::__construct($dsn, $user, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_PERSISTENT => false,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            ]);
        } catch (\Throwable $error) {
            throw new SifException('PAY_CHECKOUT_WEB_READER_CONNECTION', 503, $error);
        }
        try {
            if ($this->inTransaction() || $this->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
                || !in_array($this->getAttribute(PDO::ATTR_PERSISTENT), [false, 0, '0'], true)
                || parent::query('SELECT DATABASE()')->fetchColumn() !== $schema
                || parent::exec("SET time_zone='+00:00'") === false
                || parent::exec('SET SESSION TRANSACTION READ ONLY') === false) {
                throw new \RuntimeException('Checkout reader session unavailable');
            }
            try {
                $state = parent::query('SELECT @@SESSION.transaction_read_only')->fetchColumn();
            } catch (\PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1193) throw $error;
                $state = parent::query('SELECT @@SESSION.tx_read_only')->fetchColumn();
            }
            if (!in_array($state, [1, '1'], true)) {
                throw new \RuntimeException('Checkout reader default access mode not verified');
            }
        } catch (\Throwable $error) {
            throw new SifException('PAY_CHECKOUT_WEB_READER_SESSION', 503, $error);
        }
    }

    /**
     * Only trusted native SELECT templates with bound values, no multi-query,
     * SELECT INTO, user-variable writes, stored calls or SQL escape syntax.
     * Strip quoted literals/identifiers before inspecting statement tokens.
     * Deliberately fail closed on unfamiliar SQL; no fallback to raw PDO.
     */
    public static function assertSelect(string $sql): void
    {
        if (str_contains($sql, "\\") || str_contains($sql, "\0")) self::deny();
        $tokens = preg_replace_callback(
            "/'(?:''|[^'])*'|\"(?:\"\"|[^\"])*\"|`(?:``|[^`])*`/",
            static fn(array $m): string => str_starts_with($m[0], '`') || str_starts_with($m[0], '"')
                ? ' QUOTED_IDENTIFIER ' : ' QUOTED_VALUE ',
            $sql
        );
        if (!is_string($tokens) || preg_match('/^\s*SELECT\b/iD', $tokens) !== 1
            || preg_match('/[;#\x00-\x08\x0B\x0C\x0E-\x1F\x7F\'"`]|--|\/\*|\*\/|:=/', $tokens)
            || preg_match('/\b(?:INTO|PROCEDURE|LOAD_FILE|CALL|DO|INSERT|DELETE|REPLACE|ALTER|DROP|TRUNCATE|CREATE|GRANT|REVOKE|SET|HANDLER|PREPARE|EXECUTE)\b/i', $tokens)
            || preg_match('/(?<!@)@(?!@)/', preg_replace('/@@(?:SESSION\.|GLOBAL\.)?[A-Za-z_][A-Za-z0-9_]*/i','', $tokens) ?? '@')) {
            self::deny();
        }
        // UPDATE is valid only as the native locking-read suffix; no UPDATE
        // anywhere else. Schema-qualified/stored/unknown function calls fail.
        if (preg_match('/\bUPDATE\b/i', preg_replace('/\bFOR\s+UPDATE\b/i', '', $tokens) ?? 'UPDATE')) self::deny();
        if (preg_match('/\.\s*(?:[A-Za-z_][A-Za-z0-9_]*|QUOTED_IDENTIFIER)\s*\(/i', $tokens)) self::deny();
        preg_match_all('/\b([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $tokens, $functions);
        $allowed = [
            'SELECT','FROM','JOIN','ON','WHERE','HAVING','AND','OR','NOT','IN','EXISTS','AS','WHEN','THEN','ELSE',
            'USING','OVER','PARTITION','BY','DISTINCT','ALL','ANY','SOME','CASE','BETWEEN','VALUES',
            'COUNT','SUM','MIN','MAX','AVG','COALESCE','IFNULL','IF','NULLIF','CONCAT','CONCAT_WS',
            'LOWER','UPPER','TRIM','LTRIM','RTRIM','LENGTH','CHAR_LENGTH','CHARACTER_LENGTH','SUBSTRING','SUBSTR',
            'LEFT','RIGHT','ROUND','ABS','FLOOR','CEIL','CEILING','MOD','GREATEST','LEAST','CAST','CONVERT',
            'DECIMAL','CHAR','DATE','DATETIME','YEAR','MONTH','DAY','NOW','CURDATE','CURRENT_DATE','CURRENT_TIMESTAMP',
            'UTC_TIMESTAMP','DATE_FORMAT','TIMESTAMPDIFF','DATEDIFF','UNIX_TIMESTAMP','HEX','UNHEX','SHA2',
            'JSON_EXTRACT','JSON_UNQUOTE','JSON_VALID','JSON_CONTAINS','GROUP_CONCAT','FIND_IN_SET',
            'DATABASE','CONNECTION_ID','PS_CURRENT_THREAD_ID','GET_LOCK','RELEASE_LOCK','IS_USED_LOCK','IS_FREE_LOCK',
        ];
        foreach ($functions[1] as $function) {
            if (!in_array(strtoupper($function), $allowed, true)) self::deny();
        }
    }

    private static function deny(): never
    {
        throw SifException::unavailable('PAY_CHECKOUT_WEB_READER_SQL_DENIED');
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        self::assertSelect($query);
        if ($options !== []) self::deny();
        return parent::prepare($query);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        self::assertSelect($query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        if ($statement === 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'
            || $statement === 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY') {
            if ($this->inTransaction()) self::deny();
            $result = parent::exec($statement);
            if ($result !== false) $this->nextReadOnly = str_ends_with($statement, 'READ ONLY');
            return $result;
        }
        // UC130 temporarily bounds and restores the two native wait limits.
        if (preg_match('/^SET SESSION (?:innodb_lock_wait_timeout|lock_wait_timeout)=[1-9][0-9]{0,8}$/D', $statement)) {
            return parent::exec($statement);
        }
        self::deny();
    }

    public function beginTransaction(): bool
    {
        if ($this->inTransaction()) self::deny();
        $readOnly = $this->nextReadOnly;
        $this->nextReadOnly = false;
        // START TRANSACTION overrides the default access mode only for this
        // transaction; never SET SESSION READ WRITE. Preserve explicit RO.
        if ($readOnly) return parent::beginTransaction();
        return parent::exec('START TRANSACTION READ WRITE') !== false && $this->inTransaction();
    }

    public function commit(): bool { self::deny(); }
    public function setAttribute(int $attribute, mixed $value): bool { self::deny(); }
}
